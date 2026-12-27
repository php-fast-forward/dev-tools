<?php

declare(strict_types=1);

/**
 * Fast Forward Development Tools for PHP projects.
 *
 * This file is part of fast-forward/dev-tools project.
 *
 * @author   Felipe Sayão Lobato Abreu <github@mentordosnerds.com>
 * @license  https://opensource.org/licenses/MIT MIT License
 *
 * @see      https://github.com/php-fast-forward/
 * @see      https://github.com/php-fast-forward/dev-tools
 * @see      https://github.com/php-fast-forward/dev-tools/issues
 * @see      https://php-fast-forward.github.io/dev-tools/
 * @see      https://datatracker.ietf.org/doc/html/rfc2119
 */

namespace FastForward\DevTools\Config;

use Ergebnis\Rector\Rules\Faker\GeneratorPropertyFetchToMethodCallRector;
use FastForward\DevTools\Rector\AddMissingMethodPhpDocRector;
use FastForward\DevTools\Rector\RemoveEmptyDocBlockRector;
use FastForward\DevTools\Path\ManagedWorkspace;
use FastForward\DevTools\Path\WorkingProjectPathResolver;
use Rector\Config\RectorConfig as RectorConfigInterface;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveMixedDocblockOverruledByNativeTypeRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\Set\ValueObject\SetList;

use function Safe\getcwd;

/**
 * Provides the default Rector configuration.
 *
 * Consumers can use this as a starting point and extend it:
 *
 *     return \FastForward\DevTools\Config\RectorConfig::configure(
 *         static function (\Rector\Config\RectorConfig $rectorConfig): void {
 *             $rectorConfig->rules([
 *                 // custom rules
 *             ]);
 *         }
 *     );
 *
 * @see https://github.com/rectorphp/rector
 */
final class RectorConfig
{
    /**
     * @var list<string> stable default Rector sets; configure() also loads legacy sets on older Rector
     */
    public const array DEFAULT_SETS = [
        SetList::DEAD_CODE,
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::TYPE_DECLARATION,
        SetList::PRIVATIZATION,
    ];

    /**
     * @var list<class-string> the default Rector rules applied on top of the configured sets
     */
    public const array DEFAULT_RULES = [
        GeneratorPropertyFetchToMethodCallRector::class,
        AddMissingMethodPhpDocRector::class,
        RemoveEmptyDocBlockRector::class,
    ];

    /**
     * @var list<class-string> the Rector rules that SHOULD be skipped by default
     */
    public const array DEFAULT_SKIPPED_RULES = [
        RemoveUselessReturnTagRector::class,
        RemoveUselessParamTagRector::class,
        RemoveMixedDocblockOverruledByNativeTypeRector::class,
    ];

    /**
     * Creates the default Rector configuration.
     *
     * @param callable|null $customize optional callback to customize the configuration
     *
     * @return callable the configuration callback
     */
    public static function configure(?callable $customize = null): callable
    {
        return static function (RectorConfigInterface $rectorConfig) use ($customize): void {
            $workingDirectory = getcwd();
            $paths = WorkingProjectPathResolver::getToolingSourcePaths();
            $skipPaths = WorkingProjectPathResolver::getToolingExcludedDirectories();
            $skipRules = self::DEFAULT_SKIPPED_RULES;

            $sets = self::DEFAULT_SETS;

            // On older Rector releases the rules still live in these sets.
            // Newer releases include them in the stable sets and removed the constants.
            foreach (['INSTANCEOF', 'EARLY_RETURN'] as $legacySet) {
                $constant = SetList::class . '::' . $legacySet;
                if (\defined($constant)) {
                    $set = \constant($constant);
                    if (\is_string($set)) {
                        $sets[] = $set;
                    }
                }
            }

            $rectorConfig->sets($sets);
            $rectorConfig->paths($paths);
            $rectorConfig->skip([...$skipPaths, ...$skipRules]);
            $rectorConfig->cacheDirectory(
                ManagedWorkspace::getCacheDirectory(ManagedWorkspace::RECTOR, $workingDirectory)
            );
            $rectorConfig->importNames();
            $rectorConfig->removeUnusedImports();
            $rectorConfig->fileExtensions(['php']);
            $rectorConfig->parallel(600);
            $rectorConfig->rules(self::DEFAULT_RULES);

            $phpSets = RectorConfigInterface::configure()->withPhpSets();
            $phpSets($rectorConfig);

            self::applySafeMigrationSet($rectorConfig);

            if (null !== $customize) {
                $customize($rectorConfig);
            }
        };
    }

    /**
     * Applies the consumer's Safe migration only for a production dependency.
     *
     * @param RectorConfigInterface $rectorConfig
     */
    public static function applySafeMigrationSet(RectorConfigInterface $rectorConfig): void
    {
        // InstalledVersions also sees the PHAR's dependencies, which consumer code cannot use.
        $manifest = WorkingProjectPathResolver::getProjectPath('vendor/composer/installed.php');
        if (! is_file($manifest)) {
            return;
        }

        $installed = require $manifest;
        $safe = $installed['versions']['thecodingmachine/safe'] ?? [];
        if (false !== ($safe['dev_requirement'] ?? null) || ! \is_string($safe['install_path'] ?? null)) {
            return;
        }

        $safeRectorMigrateFile = $safe['install_path'] . '/rector-migrate.php';
        if (! is_file($safeRectorMigrateFile)) {
            return;
        }

        $callback = require_once $safeRectorMigrateFile;

        if (\is_callable($callback)) {
            $callback($rectorConfig);
        }
    }
}

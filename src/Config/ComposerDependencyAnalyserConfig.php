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

use FastForward\DevTools\Environment\Environment;
use FastForward\DevTools\Environment\EnvironmentInterface;
use FastForward\DevTools\Path\DevToolsPathResolver;
use FastForward\DevTools\Path\WorkingProjectPathResolver;
use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * Provides the default Composer Dependency Analyser configuration.
 *
 * Consumers can use this as a starting point and extend it:
 *
 *     return \FastForward\DevTools\Config\ComposerDependencyAnalyserConfig::configure(
 *         static function (\ShipMonk\ComposerDependencyAnalyser\Config\Configuration $configuration): void {
 *             $configuration->ignoreErrorsOnPackage(
 *                 'vendor/package',
 *                 [\ShipMonk\ComposerDependencyAnalyser\Config\ErrorType::UNUSED_DEPENDENCY]
 *             );
 *         }
 *     );
 *
 * @see https://github.com/shipmonk-rnd/composer-dependency-analyser
 */
final class ComposerDependencyAnalyserConfig
{
    public const string ENV_SHOW_SHADOW_DEPENDENCIES = 'FAST_FORWARD_DEV_TOOLS_SHOW_SHADOW_DEPENDENCIES';

    /**
     * Creates the default Composer Dependency Analyser configuration.
     *
     * @param callable|null $customize optional callback to customize the configuration
     * @param EnvironmentInterface|null $environment optional environment reader used to resolve overrides
     *
     * @return Configuration the configured analyser configuration
     */
    public static function configure(
        ?callable $customize = null,
        ?EnvironmentInterface $environment = null,
    ): Configuration {
        $environment ??= new Environment();
        $configuration = new Configuration();

        if (! self::shouldShowShadowDependencies($environment)) {
            self::applyIgnoresShadowDependencies($configuration);
        }

        if (DevToolsPathResolver::isRepositoryCheckout()
            && DevToolsPathResolver::getPackagePath() === WorkingProjectPathResolver::getProjectPath()) {
            self::applyPackagedRepositoryIgnores($configuration);
        }

        if (null !== $customize) {
            $customize($configuration);
        }

        return $configuration;
    }

    /**
     * The default configuration ignores shadow dependencies because Fast
     * Forward packages MAY intentionally require dependency groups. For example,
     * ecosystem or meta packages can require related PSR or framework packages
     * so consumers do not need to install every package one by one.
     *
     * @param Configuration $configuration the analyser configuration to customize
     *
     * @return Configuration the modified configuration with shadow dependencies ignored
     */
    public static function applyIgnoresShadowDependencies(Configuration $configuration): Configuration
    {
        $configuration->ignoreErrors([ErrorType::SHADOW_DEPENDENCY]);

        return $configuration;
    }

    /**
     * Determines whether shadow dependency reports SHOULD remain visible.
     *
     * @param EnvironmentInterface|null $environment optional environment reader used to resolve overrides
     *
     * @return bool
     */
    public static function shouldShowShadowDependencies(?EnvironmentInterface $environment = null): bool
    {
        $environment ??= new Environment();

        return '1' === $environment->get(self::ENV_SHOW_SHADOW_DEPENDENCIES);
    }

    /**
     * Applies the ignores required only by the packaged DevTools repository.
     *
     * @param Configuration $configuration the analyser configuration to customize
     *
     * @return Configuration the modified configuration with packaged repository ignores applied
     */
    public static function applyPackagedRepositoryIgnores(Configuration $configuration): Configuration
    {
        // The bundled tools and PHAR compression need these extensions outside the scanned source.
        $configuration->ignoreErrorsOnExtensions(
            ['ext-dom', 'ext-filter', 'ext-iconv', 'ext-libxml', 'ext-tokenizer', 'ext-xmlwriter', 'ext-zlib'],
            [ErrorType::UNUSED_DEPENDENCY],
        );

        return $configuration;
    }
}

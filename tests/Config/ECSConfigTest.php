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

namespace FastForward\DevTools\Tests\Config;

use Composer\InstalledVersions;
use FastForward\DevTools\Config\ECSConfig;
use FastForward\DevTools\Environment\Environment;
use FastForward\DevTools\Path\ManagedWorkspace;
use FastForward\DevTools\Path\WorkingProjectPathResolver;
use PhpCsFixer\Fixer\Import\GlobalNamespaceImportFixer;
use PhpCsFixer\Fixer\Phpdoc\GeneralPhpdocAnnotationRemoveFixer;
use PhpCsFixer\Fixer\Phpdoc\NoEmptyPhpdocFixer;
use PhpCsFixer\Fixer\Phpdoc\NoSuperfluousPhpdocTagsFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocNoEmptyReturnFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocToCommentFixer;
use PhpCsFixer\Fixer\Phpdoc\PhpdocAlignFixer;
use PhpCsFixer\Fixer\PhpUnit\PhpUnitTestCaseStaticMethodCallsFixer;
use PhpCsFixer\Fixer\StringNotation\SingleQuoteFixer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symplify\EasyCodingStandard\Configuration\ECSConfigBuilder;
use Symplify\EasyCodingStandard\Config\ECSConfig as ECSConfigInterface;
use Symplify\CodingStandard\Fixer\ArrayNotation\ArrayListItemNewlineFixer;

use function Safe\getcwd;

#[CoversClass(ECSConfig::class)]
#[UsesClass(Environment::class)]
#[UsesClass(ManagedWorkspace::class)]
#[UsesClass(WorkingProjectPathResolver::class)]
final class ECSConfigTest extends TestCase
{
    /**
     * @return void
     */
    #[Test]
    public function configureWillReturnECSConfigBuilder(): void
    {
        $result = ECSConfig::configure();

        self::assertInstanceOf(ECSConfigBuilder::class, $result);
    }

    /**
     * @return void
     */
    #[Test]
    public function configureWillLoadPresetsAndPreserveConsumerRuleCustomization(): void
    {
        require_once InstalledVersions::getInstallPath('symplify/easy-coding-standard')
            . '/vendor/squizlabs/php_codesniffer/autoload.php';

        $builder = ECSConfig::configure(static function (ECSConfigBuilder $config): void {
            $config->withRules([SingleQuoteFixer::class]);
            $config->withConfiguredRule(PhpdocAlignFixer::class, [
                'align' => 'vertical',
            ]);
        });
        $config = new ECSConfigInterface();

        $builder($config);

        $alignFixer = $config->make(PhpdocAlignFixer::class);
        $staticCallsFixer = $config->make(PhpUnitTestCaseStaticMethodCallsFixer::class);

        self::assertSame(
            'vertical',
            (new ReflectionProperty($alignFixer, 'configuration'))->getValue($alignFixer)['align']
        );
        self::assertSame(
            'self',
            (new ReflectionProperty($staticCallsFixer, 'configuration'))->getValue($staticCallsFixer)['call_type'],
        );
        self::assertInstanceOf(ArrayListItemNewlineFixer::class, $config->make(ArrayListItemNewlineFixer::class));
    }

    /**
     * @return void
     */
    #[Test]
    public function standalonePresetWillRegisterTheUpstreamDocblockFixers(): void
    {
        require_once InstalledVersions::getInstallPath('symplify/easy-coding-standard')
            . '/vendor/squizlabs/php_codesniffer/autoload.php';

        $config = new ECSConfigInterface();
        ECSConfig::applyPhpCsFixerSets($config);

        $family = 'Symplify\\CodingStandard\\Fixer\\Commenting\\';
        $fixers = [
            'AddMissingParamNameFixer',
            'AddMissingVarNameFixer',
            'DoubleAsteriskInlineVarFixer',
            'FixParamNameTypoFixer',
            'RemoveDeadParamFixer',
            'RemoveParamNameReferenceFixer',
            'RemoveSuperfluousReturnNameFixer',
            'RemoveSuperfluousVarNameFixer',
            'SingleLineInlineVarDocBlockFixer',
            'SwitchedTypeAndNameFixer',
        ];
        $expectedNames = array_map(static fn(string $name): string => $family . $name, $fixers);
        if (\count(array_filter($expectedNames, class_exists(...))) !== \count($expectedNames)) {
            $expectedNames = [$family . 'ParamReturnAndVarTagMalformsFixer'];
        }

        foreach ($expectedNames as $fixer) {
            self::assertInstanceOf($fixer, $config->make($fixer));
            if (method_exists($config, 'getCheckerClasses')) {
                self::assertContains($fixer, $config->getCheckerClasses());
            }
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function itWillExposeReusableDefaultSkippedRules(): void
    {
        self::assertSame([
            PhpdocToCommentFixer::class,
            NoSuperfluousPhpdocTagsFixer::class,
            NoEmptyPhpdocFixer::class,
            PhpdocNoEmptyReturnFixer::class,
            GlobalNamespaceImportFixer::class,
            GeneralPhpdocAnnotationRemoveFixer::class,
        ], ECSConfig::DEFAULT_SKIPPED_RULES);
    }

    /**
     * @return void
     */
    #[Test]
    public function applyDefaultPathsAndSkipsWillKeepWorkingWithABuilder(): void
    {
        $builder = new ECSConfigBuilder();

        self::assertInstanceOf(ECSConfigBuilder::class, ECSConfig::applyDefaultPathsAndSkips($builder, getcwd()));
    }
}

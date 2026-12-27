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

namespace FastForward\DevTools\Tests\Console\Command;

use FastForward\DevTools\Composer\Json\ComposerJsonInterface;
use FastForward\DevTools\Console\Command\UpdateComposerJsonCommand;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\GrumPhp\ManagedConfigPathSynchronizer;
use FastForward\DevTools\Path\DevToolsPathResolver;
use FastForward\DevTools\Resource\FileDiff;
use FastForward\DevTools\Resource\FileDiffer;
use FastForward\DevTools\Container\ContainerFactory;
use FastForward\DevTools\Container\ServiceProvider\DevToolsServiceProvider;
use FastForward\DevTools\Environment\Environment as DevToolsEnvironment;
use FastForward\DevTools\Environment\RuntimeEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use FastForward\DevTools\Tests\Container\UsesContainerFactory;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use ReflectionMethod;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;

use function Safe\json_decode;

#[UsesClass(ContainerFactory::class)]
#[UsesClass(DevToolsServiceProvider::class)]
#[UsesClass(DevToolsEnvironment::class)]
#[UsesClass(RuntimeEnvironment::class)]
#[CoversClass(UpdateComposerJsonCommand::class)]
#[UsesClass(DevToolsPathResolver::class)]
#[UsesClass(FileDiff::class)]
#[UsesClass(ManagedConfigPathSynchronizer::class)]
final class UpdateComposerJsonCommandTest extends TestCase
{
    use ProphecyTrait;
    use UsesContainerFactory;

    private ObjectProphecy $filesystem;

    private ObjectProphecy $composer;

    private ObjectProphecy $fileLocator;

    private ObjectProphecy $input;

    private ObjectProphecy $output;

    private ObjectProphecy $fileDiffer;

    private ObjectProphecy $logger;

    private ObjectProphecy $io;

    private UpdateComposerJsonCommand $command;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->composer = $this->prophesize(ComposerJsonInterface::class);
        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->fileLocator = $this->prophesize(FileLocatorInterface::class);
        $this->input = $this->prophesize(InputInterface::class);

        $this->input->getOption('json')
            ->willReturn(false);
        $this->input->getOption('pretty-json')
            ->willReturn(false);
        $this->output = $this->prophesize(OutputInterface::class);
        $this->fileDiffer = $this->prophesize(FileDiffer::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
        $this->setContainerEntry(LoggerInterface::class, $this->logger->reveal());
        $this->io = $this->prophesize(SymfonyStyle::class);
        $this->output->isDecorated()
            ->willReturn(false);
        $this->fileDiffer->formatForConsole(Argument::cetera())
            ->willReturn(null);
        $this->logger->log('info', Argument::cetera())->will(static function (): void {});
        $this->logger->log('notice', Argument::cetera())->will(static function (): void {});
        $this->logger->log(Argument::cetera())->will(static function (): void {});
        $this->logger->error(Argument::cetera())->will(static function (): void {});
        $this->input->getOption('dry-run')
            ->willReturn(false);
        $this->input->getOption('check')
            ->willReturn(false);
        $this->input->getOption('interactive')
            ->willReturn(false);
        $this->input->isInteractive()
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');

        $this->command = new UpdateComposerJsonCommand(
            $this->composer->reveal(),
            $this->filesystem->reveal(),
            $this->fileLocator->reveal(),
            new ManagedConfigPathSynchronizer(),
            $this->fileDiffer->reveal(),
            $this->io->reveal(),
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function managedScriptsWillSelectAnInstalledPharOrTheSourceCheckout(): void
    {
        $scripts = new ReflectionMethod($this->command, 'getScripts');

        self::assertSame(
            '@php vendor/bin/dev-tools',
            $scripts->invoke($this->command, [
                'require-dev' => [
                    'fast-forward/dev-tools' => '2.4.1',
                ],
            ])['dev-tools'],
        );
        self::assertSame(
            '@php bin/dev-tools',
            $scripts->invoke($this->command, [
                'name' => 'fast-forward/dev-tools',
            ])['dev-tools'],
        );
        foreach (['bin-dir', 'vendor-dir'] as $directory) {
            self::assertSame(
                'dev-tools',
                $scripts->invoke($this->command, [
                    'require' => [
                        'fast-forward/dev-tools' => '2.4.1',
                    ],
                    'config' => [
                        $directory => 'tools/qa',
                    ],
                ])['dev-tools'],
            );
        }
        self::assertSame(
            '@php .dev-tools/bin/dev-tools',
            $scripts->invoke($this->command, [
                'name' => 'example/package',
            ])['dev-tools'],
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function commandWillSetExpectedNameDescriptionAndHelp(): void
    {
        self::assertSame('dev-tools:sync:composer', $this->command->getName());
        self::assertSame(
            'Updates composer.json with Fast Forward dev-tools scripts and metadata.',
            $this->command->getDescription()
        );
        self::assertSame(
            'This command adds or updates composer.json scripts and managed dev-tools metadata.',
            $this->command->getHelp()
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillUpdateComposerJsonScriptsAndManagedMetadata(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileDiffer->diffContents(
            'generated dev-tools composer.json configuration',
            '/app/composer.json',
            Argument::type('string'),
            '{"name":"example/package"}',
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        )->willReturn(new FileDiff(
            FileDiff::STATUS_CHANGED,
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
            '@@ diff @@'
        ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return '@php .dev-tools/bin/dev-tools' === $composerJson['scripts']['dev-tools']
                    && '@dev-tools --fix' === $composerJson['scripts']['dev-tools:fix']
                    && ! isset($composerJson['extra']);
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillRemoveOnlyManagedGrumPhpConfigDefaultPath(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn(
                '{"name":"example/package","extra":{"grumphp":{"config-default-path":"vendor/fast-forward/dev-tools/grumphp.yml","stop_on_failure":true}}}'
            );
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
            ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return true === $composerJson['extra']['grumphp']['stop_on_failure']
                    && ! isset($composerJson['extra']['grumphp']['config-default-path']);
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillPreserveConsumerOwnedGrumPhpConfigDefaultPath(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn(
                '{"name":"example/package","extra":{"grumphp":{"config-default-path":"tools/grumphp.yml","stop_on_failure":true}}}'
            );
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
            ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return 'tools/grumphp.yml' === $composerJson['extra']['grumphp']['config-default-path']
                    && true === $composerJson['extra']['grumphp']['stop_on_failure'];
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillAddReadmeMetadataWhenReadmeExistsAndComposerJsonDoesNotDeclareReadme(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(true);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(
            'generated dev-tools composer.json configuration',
            '/app/composer.json',
            Argument::type('string'),
            '{"name":"example/package"}',
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        )->willReturn(new FileDiff(
            FileDiff::STATUS_CHANGED,
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return 'README.md' === $composerJson['readme'];
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillPreserveExistingReadmeMetadata(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package","readme":"docs/readme.md"}');
        $this->composer->getReadme()
            ->willReturn('docs/readme.md');
        $this->filesystem->exists('README.md', '/app')
            ->shouldNotBeCalled();
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(
            'generated dev-tools composer.json configuration',
            '/app/composer.json',
            Argument::type('string'),
            '{"name":"example/package","readme":"docs/readme.md"}',
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        )->willReturn(new FileDiff(
            FileDiff::STATUS_CHANGED,
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return 'docs/readme.md' === $composerJson['readme'];
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipReadmeMetadataWhenReadmeDoesNotExist(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(
            'generated dev-tools composer.json configuration',
            '/app/composer.json',
            Argument::type('string'),
            '{"name":"example/package"}',
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        )->willReturn(new FileDiff(
            FileDiff::STATUS_CHANGED,
            'Updating managed file /app/composer.json from generated dev-tools composer.json configuration.',
        ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            '/app/composer.json',
            Argument::that(static function (string $contents): bool {
                $composerJson = json_decode($contents, true);

                return ! \array_key_exists('readme', $composerJson);
            }),
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnSuccessWhenComposerFileDoesNotExist(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(false);
        $this->filesystem->readFile(Argument::cetera())->shouldNotBeCalled();
        $this->logger->log(
            'notice',
            'Composer file {file} does not exist.',
            [
                'input' => $this->input->reveal(),
                'file' => '/app/composer.json',
            ],
        )->shouldBeCalledOnce();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnSuccessWithoutWritingWhenComparisonIsUnchanged(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_UNCHANGED,
                'composer.json is already synchronized.',
            ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnFailureInCheckModeWhenComposerJsonWouldChange(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->input->getOption('check')
            ->willReturn(true);
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'composer.json must be updated.',
                '@@ diff @@',
            ))->shouldBeCalledOnce();
        $this->fileDiffer->formatForConsole('@@ diff @@', false)
            ->willReturn('@@ diff @@')
            ->shouldBeCalledOnce();
        $this->logger->log(
            'notice',
            '@@ diff @@',
            [
                'input' => $this->input->reveal(),
                'file' => '/app/composer.json',
                'diff' => '@@ diff @@',
            ],
        )
            ->shouldBeCalledOnce();
        $this->filesystem->dumpFile(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(UpdateComposerJsonCommand::FAILURE, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnSuccessInDryRunModeWhenComposerJsonWouldChange(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->input->getOption('dry-run')
            ->willReturn(true);
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'composer.json must be updated.',
            ))->shouldBeCalledOnce();
        $this->filesystem->dumpFile(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipWritingWhenInteractiveConfirmationIsDeclined(): void
    {
        $this->input->getOption('file')
            ->willReturn('/app/composer.json');
        $this->input->getOption('interactive')
            ->willReturn(true);
        $this->input->isInteractive()
            ->willReturn(true);
        $this->filesystem->exists('/app/composer.json')
            ->willReturn(true);
        $this->filesystem->readFile('/app/composer.json')
            ->willReturn('{"name":"example/package"}');
        $this->composer->getReadme()
            ->willReturn('');
        $this->filesystem->exists('README.md', '/app')
            ->willReturn(false);
        $this->fileLocator->locate('grumphp.yml', Argument::type('string'))
            ->willReturn('/app/vendor/fast-forward/dev-tools/grumphp.yml');
        $this->fileDiffer->diffContents(Argument::cetera())
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'composer.json must be updated.',
            ))->shouldBeCalledOnce();
        $this->io->askQuestion(Argument::type(ConfirmationQuestion::class))
            ->willReturn(false)
            ->shouldBeCalledOnce();
        $this->logger->log(
            'notice',
            'Skipped updating {file}.',
            [
                'input' => $this->input->reveal(),
                'file' => '/app/composer.json',
            ],
        )
            ->shouldBeCalledOnce();
        $this->filesystem->dumpFile(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(UpdateComposerJsonCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return int
     */
    private function executeCommand(): int
    {
        $reflectionMethod = new ReflectionMethod($this->command, 'execute');

        return $reflectionMethod->invoke($this->command, $this->input->reveal(), $this->output->reveal());
    }
}

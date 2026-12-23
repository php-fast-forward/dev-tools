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

use FastForward\DevTools\Console\Command\GitHooksCommand;
use FastForward\DevTools\Console\Command\Traits\LogsCommandResults;
use FastForward\DevTools\Filesystem\FinderFactory;
use FastForward\DevTools\Filesystem\FinderFactoryInterface;
use FastForward\DevTools\Filesystem\Filesystem;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\GitHooks\HookContentRenderer;
use FastForward\DevTools\Path\DevToolsPathResolver;
use FastForward\DevTools\Path\WorkingProjectPathResolver;
use FastForward\DevTools\Resource\FileDiff;
use FastForward\DevTools\Resource\FileDiffer;
use FastForward\DevTools\Resource\UnifiedDiffer;
use FastForward\DevTools\Container\ContainerFactory;
use FastForward\DevTools\Container\ServiceProvider\DevToolsServiceProvider;
use FastForward\DevTools\Environment\Environment as DevToolsEnvironment;
use FastForward\DevTools\Environment\RuntimeEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use FastForward\DevTools\Tests\Container\UsesContainerFactory;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use ReflectionMethod;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Tester\CommandTester;
use SebastianBergmann\Diff\Differ;
use SebastianBergmann\Diff\Output\UnifiedDiffOutputBuilder;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem as SymfonyFilesystem;
use Symfony\Component\Finder\Finder;

use function is_file;
use function Safe\glob;
use function Safe\mkdir;
use function Safe\file_get_contents;
use function Safe\fileperms;
use function Safe\file_put_contents;
use function Safe\unlink;
use function Safe\rmdir;

#[UsesClass(ContainerFactory::class)]
#[UsesClass(DevToolsServiceProvider::class)]
#[UsesClass(DevToolsEnvironment::class)]
#[UsesClass(RuntimeEnvironment::class)]
#[CoversClass(GitHooksCommand::class)]
#[UsesClass(DevToolsPathResolver::class)]
#[UsesClass(WorkingProjectPathResolver::class)]
#[UsesClass(FileDiff::class)]
#[UsesClass(FileDiffer::class)]
#[UsesClass(Filesystem::class)]
#[UsesClass(FinderFactory::class)]
#[UsesClass(UnifiedDiffer::class)]
#[UsesClass(HookContentRenderer::class)]
#[UsesTrait(LogsCommandResults::class)]
final class GitHooksCommandTest extends TestCase
{
    use ProphecyTrait;
    use UsesContainerFactory;

    private ObjectProphecy $filesystem;

    private ObjectProphecy $fileLocator;

    private ObjectProphecy $finderFactory;

    private ObjectProphecy $input;

    private ObjectProphecy $output;

    private ObjectProphecy $fileDiffer;

    private ObjectProphecy $logger;

    private ObjectProphecy $io;

    private GitHooksCommand $command;

    private string $sourceDirectory;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->sourceDirectory = sys_get_temp_dir() . '/git-hooks-command-test-' . bin2hex(random_bytes(4));
        mkdir($this->sourceDirectory, 0o777, true);
        file_put_contents($this->sourceDirectory . '/post-merge', '#!/bin/sh');

        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->fileLocator = $this->prophesize(FileLocatorInterface::class);
        $this->finderFactory = $this->prophesize(FinderFactoryInterface::class);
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
        $this->logger->log(Argument::cetera())->will(static function (): void {});
        $this->logger->log('notice', Argument::cetera())->will(static function (): void {});
        $this->logger->error(Argument::cetera())->will(static function (): void {});
        $this->input->getOption('dry-run')
            ->willReturn(false);
        $this->input->getOption('check')
            ->willReturn(false);
        $this->input->getOption('interactive')
            ->willReturn(false);
        $this->input->isInteractive()
            ->willReturn(false);
        $this->filesystem->getAbsolutePath('.')
            ->willReturn($this->sourceDirectory);
        $this->filesystem->readFile(Argument::containingString('/post-merge'))
            ->willReturn('#!/bin/sh');

        $this->command = new GitHooksCommand(
            $this->filesystem->reveal(),
            $this->fileLocator->reveal(),
            $this->finderFactory->reveal(),
            new HookContentRenderer(),
            $this->fileDiffer->reveal(),
            $this->io->reveal(),
        );
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        if (is_dir($this->sourceDirectory)) {
            foreach (glob($this->sourceDirectory . '/*') as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($this->sourceDirectory);
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function commandWillSetExpectedNameDescriptionAndHelp(): void
    {
        self::assertSame('git:hooks', $this->command->getName());
        self::assertSame('Installs Fast Forward Git hooks.', $this->command->getDescription());
        self::assertSame(
            'This command copies packaged Git hooks into the current repository.',
            $this->command->getHelp()
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillCopyPackagedHooks(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(false);
        $this->filesystem->copy(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge', false)
            ->shouldBeCalledOnce();
        $this->filesystem->chmod('/app/.git/hooks/post-merge', 0o755)
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Installed {hook_name} hook.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Git hook synchronization completed successfully.', Argument::type('array'))
            ->shouldBeCalledOnce();

        self::assertSame(GitHooksCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillRenderManagedGrumPhpConfigIntoPlaceholderHooks(): void
    {
        file_put_contents(
            $this->sourceDirectory . '/pre-commit',
            "DEVTOOLS_GRUMPHP_CONFIG=__DEV_TOOLS_GRUMPHP_CONFIG__\n"
        );

        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.githooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $target = $this->sourceDirectory . '-target';
        mkdir($target);
        $this->filesystem->getAbsolutePath('.githooks')
            ->willReturn($target);
        $this->filesystem->mkdir($target)
            ->shouldBeCalledOnce();
        $this->filesystem->remove(Argument::type('array'))->shouldBeCalledOnce();
        $this->filesystem->exists($target . '/post-merge')
            ->willReturn(false);
        $this->filesystem->exists($target . '/pre-commit')
            ->willReturn(false);
        $this->filesystem->readFile(Argument::containingString('/pre-commit'))
            ->willReturn("DEVTOOLS_GRUMPHP_CONFIG=__DEV_TOOLS_GRUMPHP_CONFIG__\n");
        $this->filesystem->copy(Argument::containingString('/post-merge'), $target . '/post-merge', false)
            ->shouldBeCalledOnce();
        $this->filesystem->dumpFile(
            Argument::containingString('/.dev-tools-hook-'),
            Argument::that(
                static fn(string $contents): bool => str_contains($contents, escapeshellarg('./grumphp.yml'))
            ),
        )->will(static function (array $arguments): void {
            file_put_contents($arguments[0], $arguments[1]);
        })->shouldBeCalledOnce();
        $this->filesystem->getBasename($target . '/pre-commit')->willReturn('pre-commit');
        $this->filesystem->chmod(Argument::type('string'), 0o755)
            ->shouldBeCalledTimes(2);
        $this->logger->log('info', 'Installed {hook_name} hook.', Argument::type('array'))
            ->shouldBeCalledTimes(2);
        $this->logger->log('info', 'Git hook synchronization completed successfully.', Argument::type('array'))
            ->shouldBeCalledOnce();

        try {
            self::assertSame(GitHooksCommand::SUCCESS, $this->executeCommand());
            self::assertFileExists($target . '/pre-commit');
        } finally {
            foreach (glob($target . '/*') as $file) {
                unlink($file);
            }
            rmdir($target);
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillRestoreTheFirstHookWhenTheSecondCannotBeReplaced(): void
    {
        $filesystem = new SymfonyFilesystem();
        $target = $this->sourceDirectory . '-target';
        $filesystem->mkdir($target);
        $filesystem->remove($this->sourceDirectory . '/post-merge');

        $legacy = [];
        foreach (['commit-msg', 'pre-commit'] as $name) {
            $content = file_get_contents(\dirname(__DIR__, 2) . '/Fixtures/GitHooks/' . $name . '.legacy');
            $legacy[$name] = $content;
            file_put_contents($target . '/' . $name, $content);
            $filesystem->chmod($target . '/' . $name, 0o710);
            file_put_contents($this->sourceDirectory . '/' . $name, "#!/bin/sh\nexit 0\n");
            $this->filesystem->readFile(
                Argument::containingString(basename($this->sourceDirectory) . '/' . $name)
            )->willReturn("#!/bin/sh\nexit 0\n");
            $this->filesystem->exists($target . '/' . $name)->willReturn(true);
        }

        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.githooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);
        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder());
        $this->filesystem->getAbsolutePath('.githooks')
            ->willReturn($target);
        $this->filesystem->mkdir($target)
            ->shouldBeCalledOnce();
        $this->filesystem->readFile($target . '/commit-msg')->willReturn($legacy['commit-msg']);
        $this->filesystem->readFile($target . '/pre-commit')->will(
            static fn(): string => "#!/bin/sh\nexit 0\n" === file_get_contents($target . '/commit-msg')
                    ? 'A competing update'
                    : $legacy['pre-commit']
        );
        $this->fileDiffer->diff(Argument::type('string'), Argument::type('string'))
            ->willReturn(new FileDiff(FileDiff::STATUS_CHANGED, 'Changed summary'));
        $this->filesystem->dumpFile(Argument::type('string'), Argument::type('string'))
            ->will(static function (array $args) use ($filesystem): void {
                $filesystem->dumpFile($args[0], $args[1]);
            });
        $this->filesystem->chmod(Argument::type('string'), Argument::type('int'))
            ->will(static function (array $args) use ($filesystem): void {
                $filesystem->chmod($args[0], $args[1]);
            });
        $this->filesystem->remove(Argument::type('array'))
            ->will(static function (array $args) use ($filesystem): void {
                $filesystem->remove($args[0]);
            });

        try {
            self::assertSame(GitHooksCommand::FAILURE, $this->executeCommand());
            foreach ($legacy as $name => $contents) {
                self::assertSame($contents, file_get_contents($target . '/' . $name));
                self::assertSame(0o710, fileperms($target . '/' . $name) & 0o777);
            }
            self::assertSame([], glob($target . '/.dev-tools-*'));
        } finally {
            $filesystem->remove($target);
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipExistingHooksWhenNoOverwriteIsRequested(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(true);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(true);
        $this->logger->log(
            'notice',
            'Skipped existing {hook_name} hook.',
            [
                'input' => $this->input->reveal(),
                'hook_name' => 'post-merge',
                'hook_path' => '/app/.git/hooks/post-merge',
            ],
        )
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Git hook synchronization completed successfully.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->filesystem->copy(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(GitHooksCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnFailureInCheckModeWhenHookWouldChange(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);
        $this->input->getOption('check')
            ->willReturn(true);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(true);
        $this->fileDiffer->diff(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge')
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'Changed summary',
                "@@ -1 +1 @@\n-old\n+new",
            ))->shouldBeCalledOnce();
        $this->fileDiffer->formatForConsole("@@ -1 +1 @@\n-old\n+new", false)
            ->willReturn("@@ -1 +1 @@\n-old\n+new")
            ->shouldBeCalledOnce();
        $this->logger->log(
            'notice',
            'Changed summary',
            [
                'input' => $this->input->reveal(),
                'hook_name' => 'post-merge',
                'hook_path' => '/app/.git/hooks/post-merge',
            ],
        )
            ->shouldBeCalledOnce();
        $this->logger->log(
            'notice',
            "@@ -1 +1 @@\n-old\n+new",
            [
                'input' => $this->input->reveal(),
                'hook_name' => 'post-merge',
                'hook_path' => '/app/.git/hooks/post-merge',
                'diff' => "@@ -1 +1 @@\n-old\n+new",
            ],
        )
            ->shouldBeCalledOnce();
        $this->logger->error('One or more Git hooks require synchronization updates.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->filesystem->copy(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(GitHooksCommand::FAILURE, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipReplacingHookWhenInteractiveConfirmationIsDeclined(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);
        $this->input->getOption('interactive')
            ->willReturn(true);
        $this->input->isInteractive()
            ->willReturn(true);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(true);
        $this->fileDiffer->diff(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge')
            ->willReturn(new FileDiff(
                FileDiff::STATUS_CHANGED,
                'Changed summary',
                "@@ -1 +1 @@\n-old\n+new",
            ))->shouldBeCalledOnce();
        $this->fileDiffer->formatForConsole("@@ -1 +1 @@\n-old\n+new", false)
            ->willReturn("@@ -1 +1 @@\n-old\n+new")
            ->shouldBeCalledOnce();
        $this->io->askQuestion(Argument::type(ConfirmationQuestion::class))
            ->willReturn(false)
            ->shouldBeCalledOnce();
        $this->logger->log(
            'notice',
            'Skipped replacing {hook_path}.',
            [
                'input' => $this->input->reveal(),
                'hook_name' => 'post-merge',
                'hook_path' => '/app/.git/hooks/post-merge',
            ],
        )
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Git hook synchronization completed successfully.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->filesystem->copy(Argument::cetera())->shouldNotBeCalled();

        self::assertSame(GitHooksCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillRemoveDriftedHookBeforeReplacingIt(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(true);
        $this->fileDiffer->diff(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge')
            ->willReturn(new FileDiff(FileDiff::STATUS_CHANGED, 'Changed summary'))
            ->shouldBeCalledOnce();
        $this->filesystem->remove('/app/.git/hooks/post-merge')
            ->shouldBeCalledOnce();
        $this->filesystem->copy(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge', false)
            ->shouldBeCalledOnce();
        $this->filesystem->chmod('/app/.git/hooks/post-merge', 0o755)
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Installed {hook_name} hook.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Git hook synchronization completed successfully.', Argument::type('array'))
            ->shouldBeCalledOnce();

        self::assertSame(GitHooksCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return iterable<string, array{int, string, string, int, bool}>
     */
    public static function executableModeCases(): iterable
    {
        yield 'nonexecutable check' => [0o644, 'regular', 'check', 1, false];
        yield 'nonexecutable dry run' => [0o644, 'regular', 'dry-run', 0, false];
        yield 'nonexecutable sync' => [0o644, 'regular', 'sync', 0, true];
        yield 'nonexecutable no overwrite' => [0o644, 'regular', 'no-overwrite', 0, false];
        yield 'executable check' => [0o755, 'regular', 'check', 0, false];
        yield 'executable dry run' => [0o755, 'regular', 'dry-run', 0, false];
        yield 'executable sync' => [0o755, 'regular', 'sync', 0, false];
        yield 'changed content check' => [0o644, 'changed', 'check', 1, false];
        yield 'changed content dry run' => [0o644, 'changed', 'dry-run', 0, false];
        yield 'user content no overwrite' => [0o644, 'changed', 'no-overwrite', 0, false];
        yield 'symlink check' => [0o644, 'symlink', 'check', 0, false];
        yield 'symlink dry run' => [0o644, 'symlink', 'dry-run', 0, false];
        yield 'symlink sync' => [0o644, 'symlink', 'sync', 0, false];
    }

    /**
     * @param int $mode
     * @param string $kind
     * @param string $operation
     * @param int $expectedStatus
     * @param bool $updated
     *
     * @return void
     */
    #[Test]
    #[DataProvider('executableModeCases')]
    public function executeWillDetectAndRepairOnlyRegularHookModeDrift(
        int $mode,
        string $kind,
        string $operation,
        int $expectedStatus,
        bool $updated
    ): void {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            self::markTestSkipped('Unix executable mode checks require a Unix filesystem.');
        }

        $filesystem = new Filesystem();
        $target = $this->sourceDirectory . '-target';
        $filesystem->mkdir($target);
        $hookPath = $target . '/post-merge';
        $contents = 'changed' === $kind ? "#!/bin/sh\n# User-owned hook\n" : '#!/bin/sh';
        $filePath = 'symlink' === $kind ? $target . '/user-owned-file' : $hookPath;

        try {
            $filesystem->dumpFile($filePath, $contents);
            $filesystem->chmod($filePath, $mode);
            if ('symlink' === $kind) {
                $filesystem->symlink($filePath, $hookPath);
            }
            clearstatcache();

            $command = new GitHooksCommand(
                $filesystem,
                new FileLocator(),
                new FinderFactory(),
                new HookContentRenderer(),
                new FileDiffer($filesystem, new UnifiedDiffer(new Differ(new UnifiedDiffOutputBuilder()))),
                $this->io->reveal(),
            );
            $tester = new CommandTester($command);
            $status = $tester->execute([
                '--source' => $this->sourceDirectory,
                '--target' => $target,
                ...('sync' === $operation ? [] : [
                    '--' . $operation => true,
                ]),
            ], [
                'interactive' => false,
            ]);
            clearstatcache();

            self::assertSame($expectedStatus, $status);
            self::assertSame($updated ? 0o755 : $mode, fileperms($filePath) & 0o777);
            self::assertSame($contents, file_get_contents($filePath));
            self::assertSame('symlink' === $kind, is_link($hookPath));
        } finally {
            $filesystem->remove($target);
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReportInstallFailureWhenReplacementStillCannotBeWritten(): void
    {
        $this->input->getOption('source')
            ->willReturn('resources/git-hooks');
        $this->input->getOption('target')
            ->willReturn('.git/hooks');
        $this->input->getOption('no-overwrite')
            ->willReturn(false);

        $this->fileLocator->locate('resources/git-hooks')
            ->willReturn($this->sourceDirectory);
        $this->finderFactory->create()
            ->willReturn(new Finder())
            ->shouldBeCalledOnce();
        $this->filesystem->getAbsolutePath('.git/hooks')
            ->willReturn('/app/.git/hooks');
        $this->filesystem->exists('/app/.git/hooks/post-merge')
            ->willReturn(true);
        $this->fileDiffer->diff(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge')
            ->willReturn(new FileDiff(FileDiff::STATUS_CHANGED, 'Changed summary'))
            ->shouldBeCalledOnce();
        $this->filesystem->remove('/app/.git/hooks/post-merge')
            ->shouldBeCalledOnce();
        $this->filesystem->copy(Argument::containingString('/post-merge'), '/app/.git/hooks/post-merge', false)
            ->willThrow(
                new IOException('Target file could not be opened for writing.', 0, null, '/app/.git/hooks/post-merge')
            )
            ->shouldBeCalledOnce();
        $this->filesystem->getBasename('/app/.git/hooks/post-merge')
            ->willReturn('post-merge')
            ->shouldBeCalledOnce();
        $this->logger->error(
            'Failed to install {hook_name} hook automatically. Remove or unlock {hook_path} and rerun git-hooks.',
            Argument::that(
                static fn(array $context): bool => $context['input'] instanceof InputInterface
                    && 'post-merge' === $context['hook_name']
                    && '/app/.git/hooks/post-merge' === $context['hook_path']
                    && '/app/.git/hooks/post-merge' === $context['file']
                    && null === $context['line']
                    && str_contains((string) $context['error'], 'Target file could not be opened for writing.')
            ),
        )->shouldBeCalledOnce();
        $this->logger->error('One or more Git hooks could not be installed automatically.', Argument::type('array'))
            ->shouldBeCalledOnce();
        $this->filesystem->chmod(Argument::cetera())
            ->shouldNotBeCalled();

        self::assertSame(GitHooksCommand::FAILURE, $this->executeCommand());
    }

    /**
     * @param bool $rendered
     * @param bool $dryRun
     * @param bool $check
     *
     * @return void
     */
    #[Test]
    #[DataProvider('missingHookPreviewModes')]
    public function executeWillNotInstallMissingHooksInPreviewModes(bool $rendered, bool $dryRun, bool $check): void
    {
        $target = $this->sourceDirectory . '/missing/hooks';
        $this->input->getOption('source')
            ->willReturn($this->sourceDirectory);
        $this->input->getOption('target')
            ->willReturn($target);
        $this->input->getOption('no-overwrite')
            ->willReturn(false);
        $this->input->getOption('interactive')
            ->willReturn(true);
        $this->input->getOption('dry-run')
            ->willReturn($dryRun);
        $this->input->getOption('check')
            ->willReturn($check);
        $this->fileLocator->locate($this->sourceDirectory)
            ->willReturn($this->sourceDirectory);
        $this->filesystem->getAbsolutePath($target)
            ->willReturn($target);
        $this->filesystem->exists($target . '/post-merge')->willReturn(false);
        $this->filesystem->readFile($this->sourceDirectory . '/post-merge')
            ->willReturn(
                $rendered ? '#!/bin/sh\n' . HookContentRenderer::MANAGED_GRUMPHP_CONFIG_PLACEHOLDER : '#!/bin/sh'
            );
        $this->finderFactory->create()
            ->willReturn(new Finder());
        $this->filesystem->copy(Argument::cetera())->shouldNotBeCalled();
        $this->filesystem->dumpFile(Argument::cetera())->shouldNotBeCalled();
        $this->filesystem->chmod(Argument::cetera())->shouldNotBeCalled();
        $this->filesystem->remove(Argument::cetera())->shouldNotBeCalled();
        $this->filesystem->mkdir(Argument::cetera())->shouldNotBeCalled();
        $this->io->askQuestion(Argument::cetera())->shouldNotBeCalled();
        $this->logger->log('notice', 'Git hook {hook_path} is missing and would be installed.', Argument::type('array'))
            ->shouldBeCalledOnce();

        self::assertSame($check ? GitHooksCommand::FAILURE : GitHooksCommand::SUCCESS, $this->executeCommand());
        self::assertDirectoryDoesNotExist($this->sourceDirectory . '/missing');
    }

    /**
     * @return iterable
     */
    public static function missingHookPreviewModes(): iterable
    {
        foreach ([false, true] as $rendered) {
            yield [$rendered, true, false];
            yield [$rendered, false, true];
            yield [$rendered, true, true];
        }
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

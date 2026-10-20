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
use FastForward\DevTools\Console\Command\Traits\LogsCommandResults;
use FastForward\DevTools\Console\Command\WikiCommand;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\Git\GitClientInterface;
use FastForward\DevTools\Path\DevToolsPathResolver;
use FastForward\DevTools\Process\ProcessBuilderInterface;
use FastForward\DevTools\Process\ProcessQueueInterface;
use FastForward\DevTools\Path\ManagedWorkspace;
use FastForward\DevTools\Project\ProjectCapabilities;
use FastForward\DevTools\Project\ProjectCapabilitiesResolverInterface;
use FastForward\DevTools\Path\WorkingProjectPathResolver;
use FastForward\DevTools\Container\ContainerFactory;
use FastForward\DevTools\Container\ServiceProvider\DevToolsServiceProvider;
use FastForward\DevTools\Environment\Environment as DevToolsEnvironment;
use FastForward\DevTools\Environment\RuntimeEnvironment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use FastForward\DevTools\Tests\Container\UsesContainerFactory;
use ReflectionMethod;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

use function Safe\getcwd;

#[UsesClass(ContainerFactory::class)]
#[UsesClass(DevToolsServiceProvider::class)]
#[UsesClass(DevToolsEnvironment::class)]
#[UsesClass(RuntimeEnvironment::class)]
#[CoversClass(WikiCommand::class)]
#[UsesClass(DevToolsPathResolver::class)]
#[UsesClass(ManagedWorkspace::class)]
#[UsesClass(ProjectCapabilities::class)]
#[UsesClass(WorkingProjectPathResolver::class)]
#[UsesTrait(LogsCommandResults::class)]
final class WikiCommandTest extends TestCase
{
    use ProphecyTrait;
    use UsesContainerFactory;

    private ObjectProphecy $processBuilder;

    private ObjectProphecy $processQueue;

    private ObjectProphecy $composer;

    private ObjectProphecy $filesystem;

    private ObjectProphecy $gitClient;

    private ObjectProphecy $projectCapabilitiesResolver;

    private ObjectProphecy $logger;

    private ObjectProphecy $input;

    private ObjectProphecy $output;

    private ObjectProphecy $process;

    private WikiCommand $command;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->processBuilder = $this->prophesize(ProcessBuilderInterface::class);
        $this->processQueue = $this->prophesize(ProcessQueueInterface::class);
        $this->composer = $this->prophesize(ComposerJsonInterface::class);
        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->gitClient = $this->prophesize(GitClientInterface::class);
        $this->projectCapabilitiesResolver = $this->prophesize(ProjectCapabilitiesResolverInterface::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
        $this->setContainerEntry(LoggerInterface::class, $this->logger->reveal());
        $this->input = $this->prophesize(InputInterface::class);
        $this->output = $this->prophesize(OutputInterface::class);
        $this->process = $this->prophesize(Process::class);

        $this->composer->getDescription()
            ->willReturn('Fast Forward Dev Tools plugin');
        $this->composer->getAutoload('psr-4')
            ->willReturn([
                'FastForward\\DevTools\\' => 'src/',
            ]);
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities(['src/'], 'FastForward\\DevTools', false, false, true, true));
        $this->input->getOption('target')
            ->willReturn('.github/wiki');
        $this->input->getOption('cache-dir')
            ->willReturn(ManagedWorkspace::getCacheDirectory(ManagedWorkspace::PHPDOC));
        $this->input->getOption('cache')
            ->willReturn(false);
        $this->input->getOption('no-cache')
            ->willReturn(false);
        $this->input->getOption('init')
            ->willReturn(false);
        $this->input->getOption('json')
            ->willReturn(false);
        $this->input->getOption('pretty-json')
            ->willReturn(false);
        $this->processBuilder->withArgument(Argument::any())->willReturn($this->processBuilder->reveal());
        $this->processBuilder->withArgument(Argument::any(), Argument::any())->willReturn(
            $this->processBuilder->reveal()
        );
        $this->processBuilder->build([DevToolsPathResolver::getPreferredToolBinaryPath('phpdoc')])
            ->willReturn($this->process->reveal());

        $this->command = new WikiCommand(
            $this->processBuilder->reveal(),
            $this->processQueue->reveal(),
            $this->composer->reveal(),
            $this->filesystem->reveal(),
            $this->gitClient->reveal(),
            $this->projectCapabilitiesResolver->reveal(),
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnSuccessWhenProcessQueueSucceeds(): void
    {
        $this->processBuilder->withArgument(
            '--template',
            DevToolsPathResolver::getPreferredVendorPath('vendor/saggre/phpdocumentor-markdown/themes/markdown')
        )
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processBuilder->withArgument(
            '--cache-folder',
            ManagedWorkspace::getCacheDirectory(ManagedWorkspace::PHPDOC)
        )
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->filesystem->getAbsolutePath('src/')
            ->willReturn(getcwd() . '/src')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--directory', getcwd() . '/src')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(WikiCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log('info', 'Generating wiki documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))
            ->shouldBeCalled();
        $this->logger->log(
            'info',
            'Wiki documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSuppressProgressLogWhenJsonIsRequested(): void
    {
        $this->input->getOption('json')
            ->willReturn(true);
        $this->input->getOption('pretty-json')
            ->willReturn(false);
        $this->processBuilder->withArgument(
            '--template',
            DevToolsPathResolver::getPreferredVendorPath('vendor/saggre/phpdocumentor-markdown/themes/markdown')
        )
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processBuilder->withArgument(
            '--cache-folder',
            ManagedWorkspace::getCacheDirectory(ManagedWorkspace::PHPDOC)
        )
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->filesystem->getAbsolutePath('src/')
            ->willReturn(getcwd() . '/src')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--directory', getcwd() . '/src')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run(Argument::type(OutputInterface::class))
            ->willReturn(WikiCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log(
            'info',
            'Wiki documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWithNoCacheWillSkipPhpDocumentorCacheFolder(): void
    {
        $this->input->getOption('no-cache')
            ->willReturn(true);
        $this->processBuilder->withArgument('--cache-folder', Argument::cetera())
            ->shouldNotBeCalled();
        $this->filesystem->getAbsolutePath('src/')
            ->willReturn(getcwd() . '/src')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--directory', getcwd() . '/src')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(WikiCommand::SUCCESS)
            ->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipWhenWikiTargetDoesNotExist(): void
    {
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities([], null, false, false, false, false));
        $this->processQueue->add(Argument::cetera())
            ->shouldNotBeCalled();
        $this->logger->log('info', 'Generating wiki documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))->shouldBeCalled();
        $this->logger->log(
            'warning',
            'Skipping wiki documentation generation because the wiki target does not exist at {target}.',
            Argument::that(static fn(array $context): bool => '.github/wiki' === $context['target']
                && $context['input'] instanceof InputInterface),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    #[TestWith(['./.github/wiki'])]
    #[TestWith(['.github/wiki/'])]
    public function executeWillTreatEquivalentDefaultWikiTargetsAsDefault(string $target): void
    {
        $this->input->getOption('target')
            ->willReturn($target);
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities([], null, false, false, false, false));
        $this->processQueue->add(Argument::cetera())
            ->shouldNotBeCalled();
        $this->logger->log('info', 'Generating wiki documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))->shouldBeCalled();
        $this->logger->log(
            'warning',
            'Skipping wiki documentation generation because the wiki target does not exist at {target}.',
            Argument::that(static fn(array $context): bool => $target === $context['target']
                && $context['input'] instanceof InputInterface),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillGenerateWhenCustomWikiTargetDoesNotExist(): void
    {
        $this->input->getOption('target')
            ->willReturn('build/wiki');
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities(['src/'], 'FastForward\\DevTools', false, false, false, true));
        $this->filesystem->getAbsolutePath('src/')
            ->willReturn(getcwd() . '/src')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--target', 'build/wiki')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--directory', getcwd() . '/src')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(WikiCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log('info', 'Generating wiki documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))->shouldBeCalled();
        $this->logger->log(
            'info',
            'Wiki documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();
        $this->logger->log(
            'warning',
            'Skipping wiki documentation generation because the wiki target does not exist at {target}.',
            Argument::cetera(),
        )->shouldNotBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipWhenNoApiDirectoriesAreDetected(): void
    {
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities([], null, false, false, true, false));
        $this->processQueue->add(Argument::cetera())
            ->shouldNotBeCalled();
        $this->logger->log('info', 'Generating wiki documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))->shouldBeCalled();
        $this->logger->log(
            'warning',
            'Skipping wiki documentation generation because no autoloaded PHP API directories were detected.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @param string $origin
     * @param string $wiki
     *
     * @return void
     */
    #[Test]
    #[TestWith(['https://github.com/example/project', 'https://github.com/example/project.wiki.git'])]
    #[TestWith(['https://github.com/example/project/', 'https://github.com/example/project.wiki.git'])]
    #[TestWith(['https://github.com/example/project.git', 'https://github.com/example/project.wiki.git'])]
    #[TestWith(['ssh://git@github.com/example/project', 'ssh://git@github.com/example/project.wiki.git'])]
    #[TestWith(['ssh://git@github.com/example/project.git', 'ssh://git@github.com/example/project.wiki.git'])]
    #[TestWith(['git@github.com:example/project', 'git@github.com:example/project.wiki.git'])]
    #[TestWith(['git@github.com:example/my.git.repo.git', 'git@github.com:example/my.git.repo.wiki.git'])]
    public function executeWithInitWillAddWikiRemote(string $origin, string $wiki): void
    {
        $this->input->getOption('init')
            ->willReturn(true);
        $this->filesystem->getAbsolutePath('.github/wiki')
            ->willReturn(getcwd() . '/.github/wiki');
        $this->filesystem->exists(getcwd() . '/.github/wiki')->willReturn(false);
        $this->gitClient->getConfig('remote.origin.url', getcwd())
            ->willReturn($origin);
        $this->processBuilder->withArgument($wiki)
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalledOnce();
        $this->processBuilder->build('git')
            ->willReturn($this->process->reveal());
        $this->processQueue->add($this->process->reveal(), Argument::cetera())->shouldBeCalledOnce();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(WikiCommand::SUCCESS);
        $this->logger->log(
            'info',
            'Wiki submodule initialized successfully.',
            Argument::type('array')
        )->shouldBeCalledOnce();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWithInitWillSkipExistingWikiSubmodule(): void
    {
        $this->input->getOption('init')
            ->willReturn(true);
        $this->filesystem->getAbsolutePath('.github/wiki')
            ->willReturn('/repo/.github/wiki');
        $this->filesystem->exists('/repo/.github/wiki')
            ->willReturn(true);
        $this->logger->log(
            'info',
            'Wiki submodule already exists at {wiki_submodule_path}.',
            Argument::that(fn(array $context): bool => '/repo/.github/wiki' === $context['wiki_submodule_path']
                && $this->input->reveal() === $context['input']),
        )->shouldBeCalled();

        self::assertSame(WikiCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return int
     */
    private function executeCommand(): int
    {
        return (new ReflectionMethod($this->command, 'execute'))
            ->invoke($this->command, $this->input->reveal(), $this->output->reveal());
    }
}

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
use FastForward\DevTools\Console\Command\DocsCommand;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\Filesystem\Filesystem;
use Fiber;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\NullOutput;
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
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;
use Twig\Environment;

use function Safe\file_get_contents;

#[UsesClass(ContainerFactory::class)]
#[UsesClass(DevToolsServiceProvider::class)]
#[UsesClass(DevToolsEnvironment::class)]
#[UsesClass(RuntimeEnvironment::class)]
#[CoversClass(DocsCommand::class)]
#[UsesClass(Filesystem::class)]
#[UsesClass(DevToolsPathResolver::class)]
#[UsesClass(ManagedWorkspace::class)]
#[UsesClass(ProjectCapabilities::class)]
#[UsesClass(WorkingProjectPathResolver::class)]
#[UsesTrait(LogsCommandResults::class)]
final class DocsCommandTest extends TestCase
{
    use ProphecyTrait;
    use UsesContainerFactory;

    private ObjectProphecy $processBuilder;

    private ObjectProphecy $processQueue;

    private ObjectProphecy $renderer;

    private ObjectProphecy $filesystem;

    private ObjectProphecy $composer;

    private ObjectProphecy $projectCapabilitiesResolver;

    private ObjectProphecy $logger;

    private ObjectProphecy $input;

    private ObjectProphecy $output;

    private ObjectProphecy $process;

    private DocsCommand $command;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->processBuilder = $this->prophesize(ProcessBuilderInterface::class);
        $this->processQueue = $this->prophesize(ProcessQueueInterface::class);
        $this->renderer = $this->prophesize(Environment::class);
        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->composer = $this->prophesize(ComposerJsonInterface::class);
        $this->projectCapabilitiesResolver = $this->prophesize(ProjectCapabilitiesResolverInterface::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
        $this->setContainerEntry(LoggerInterface::class, $this->logger->reveal());
        $this->input = $this->prophesize(InputInterface::class);
        $this->output = $this->prophesize(OutputInterface::class);
        $this->process = $this->prophesize(Process::class);

        $this->input->getOption('source')
            ->willReturn('docs');
        $this->input->getOption('target')
            ->willReturn(ManagedWorkspace::getOutputDirectory());
        $this->input->getOption('cache-dir')
            ->willReturn(ManagedWorkspace::getCacheDirectory(ManagedWorkspace::PHPDOC));
        $this->input->getOption('template')
            ->willReturn('vendor/fast-forward/phpdoc-bootstrap-template');
        $this->input->getOption('cache')
            ->willReturn(false);
        $this->input->getOption('no-cache')
            ->willReturn(false);
        $this->input->getOption('progress')
            ->willReturn(false);
        $this->input->getOption('json')
            ->willReturn(false);
        $this->input->getOption('pretty-json')
            ->willReturn(false);
        $this->output->getVerbosity()
            ->willReturn(OutputInterface::VERBOSITY_NORMAL);
        $this->output->isDecorated()
            ->willReturn(false);
        $this->output->getFormatter()
            ->willReturn(new OutputFormatter());
        $this->filesystem->getAbsolutePath('docs')
            ->willReturn('/repo/docs');
        $this->filesystem->getAbsolutePath(ManagedWorkspace::getOutputDirectory())
            ->willReturn('/repo/.dev-tools');
        $this->filesystem->getAbsolutePath(ManagedWorkspace::getCacheDirectory(ManagedWorkspace::PHPDOC))
            ->willReturn('/repo/.dev-tools/cache/phpdoc');
        $this->filesystem->getAbsolutePath('phpdocumentor.xml', '/repo/.dev-tools/cache/phpdoc')
            ->willReturn('/repo/.dev-tools/cache/phpdoc/phpdocumentor.xml');
        $this->filesystem->getAbsolutePath('phpdocumentor.xml', sys_get_temp_dir())
            ->willReturn(sys_get_temp_dir() . '/phpdocumentor.xml');
        $this->filesystem->makePathRelative('/repo/docs')
            ->willReturn('docs');
        $this->filesystem->exists('/repo/docs')
            ->willReturn(true);
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities(['src/'], 'FastForward\\DevTools', true, false, false, true));
        $this->composer->getAutoload('psr-4')
            ->willReturn([
                'FastForward\\DevTools\\' => 'src/',
            ]);
        $this->composer->getName()
            ->willReturn('fast-forward/dev-tools');
        $this->renderer->render(
            'phpdocumentor.xml',
            Argument::that(
                static fn(array $context): bool => DevToolsPathResolver::getPreferredVendorPath(
                    'vendor/fast-forward/phpdoc-bootstrap-template'
                ) === $context['template']
                    && ['src/'] === $context['apiDirectories']
            )
        )
            ->willReturn('<phpdocumentor />');
        $this->processBuilder->withArgument(Argument::any())->willReturn($this->processBuilder->reveal());
        $this->processBuilder->withArgument(Argument::any(), Argument::any())->willReturn(
            $this->processBuilder->reveal()
        );
        $this->processBuilder->build([DevToolsPathResolver::getPreferredToolBinaryPath('phpdoc')])
            ->willReturn($this->process->reveal());

        $this->command = new DocsCommand(
            $this->processBuilder->reveal(),
            $this->processQueue->reveal(),
            $this->renderer->reveal(),
            $this->filesystem->reveal(),
            $this->composer->reveal(),
            $this->projectCapabilitiesResolver->reveal(),
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillSkipWhenGuideAndApiSourcesAreMissing(): void
    {
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities([], null, false, false, false, false));
        $this->processQueue->add(Argument::cetera())
            ->shouldNotBeCalled();
        $this->logger->log('info', 'Generating API documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))
            ->shouldBeCalled();
        $this->logger->log(
            'warning',
            'Skipping API documentation generation because no guide source or autoloaded PHP API directories were detected.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface),
        )->shouldBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillFailWhenCustomGuideSourceDoesNotExist(): void
    {
        $this->input->getOption('source')
            ->willReturn('missing-guides');
        $this->filesystem->getAbsolutePath('missing-guides')
            ->willReturn('/repo/missing-guides');
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities(['src/'], 'FastForward\\DevTools', false, false, false, true));
        $this->processQueue->add(Argument::cetera())
            ->shouldNotBeCalled();
        $this->logger->log('info', 'Generating API documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))
            ->shouldBeCalled();
        $this->logger->error(
            'Source directory not found: {source}',
            Argument::that(static fn(array $context): bool => '/repo/missing-guides' === $context['source']
                && $context['input'] instanceof InputInterface),
        )->shouldBeCalled();

        self::assertSame(DocsCommand::FAILURE, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    #[TestWith(['./docs'])]
    #[TestWith(['docs/'])]
    public function executeWillTreatEquivalentDefaultGuideSourcesAsDefault(string $sourceOption): void
    {
        $this->input->getOption('source')
            ->willReturn($sourceOption);
        $this->filesystem->getAbsolutePath($sourceOption)
            ->willReturn('/repo/docs');
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities(['src/'], 'FastForward\\DevTools', false, false, false, true));
        $this->filesystem->dumpFile('phpdocumentor.xml', '<phpdocumentor />', '/repo/.dev-tools/cache/phpdoc')
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(DocsCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log('info', 'Generating API documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))
            ->shouldBeCalled();
        $this->logger->log(
            'info',
            'API documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();
        $this->logger->error(Argument::cetera())
            ->shouldNotBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnSuccessWhenProcessQueueSucceeds(): void
    {
        $this->filesystem->remove(Argument::any())->shouldNotBeCalled();
        $this->filesystem->dumpFile('phpdocumentor.xml', '<phpdocumentor />', '/repo/.dev-tools/cache/phpdoc')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--cache-folder', '/repo/.dev-tools/cache/phpdoc')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(DocsCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log('info', 'Generating API documentation...', Argument::that(
            static fn(array $context): bool => $context['input'] instanceof InputInterface
        ))
            ->shouldBeCalled();
        $this->logger->log(
            'info',
            'API documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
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
        $this->filesystem->dumpFile('phpdocumentor.xml', '<phpdocumentor />', '/repo/.dev-tools/cache/phpdoc')
            ->shouldBeCalled();
        $this->processBuilder->withArgument('--cache-folder', '/repo/.dev-tools/cache/phpdoc')
            ->willReturn($this->processBuilder->reveal())
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run(Argument::type(OutputInterface::class))
            ->willReturn(DocsCommand::SUCCESS)
            ->shouldBeCalled();
        $this->logger->log(
            'info',
            'API documentation generated successfully.',
            Argument::that(static fn(array $context): bool => $context['input'] instanceof InputInterface
                && $context['output'] instanceof OutputInterface),
        )->shouldBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWithNoCacheWillSkipPhpDocumentorCacheFolder(): void
    {
        $this->input->getOption('no-cache')
            ->willReturn(true);
        $this->filesystem->dumpFile('phpdocumentor.xml', '<phpdocumentor />', Argument::type('string'))
            ->shouldBeCalled();
        $this->filesystem->getAbsolutePath('phpdocumentor.xml', Argument::type('string'))
            ->will(static fn(array $arguments): string => $arguments[1] . '/phpdocumentor.xml');
        $this->filesystem->remove(Argument::type('string'))
            ->will(static function (array $arguments): void {
                (new Filesystem())->remove($arguments[0]);
            })
            ->shouldBeCalledOnce();
        $this->processBuilder->withArgument('--cache-folder', Argument::cetera())
            ->shouldNotBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(DocsCommand::SUCCESS)
            ->shouldBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillGenerateGuideOnlyDocumentationWhenNoApiSourceIsDetected(): void
    {
        $this->projectCapabilitiesResolver->resolve(Argument::any(), Argument::any())
            ->willReturn(new ProjectCapabilities([], null, true, false, false, false));
        $this->renderer->render(
            'phpdocumentor.xml',
            Argument::that(
                static fn(array $context): bool => [] === $context['apiDirectories']
                    && 'docs' === $context['guidePath']
                    && null === $context['defaultPackageName']
            )
        )
            ->willReturn('<phpdocumentor />')
            ->shouldBeCalled();
        $this->filesystem->dumpFile('phpdocumentor.xml', '<phpdocumentor />', '/repo/.dev-tools/cache/phpdoc')
            ->shouldBeCalled();
        $this->processQueue->add($this->process->reveal(), Argument::cetera())
            ->shouldBeCalled();
        $this->processQueue->run($this->output->reveal())
            ->willReturn(DocsCommand::SUCCESS)
            ->shouldBeCalled();

        self::assertSame(DocsCommand::SUCCESS, $this->executeCommand());
    }

    /**
     * @param int|string $firstResult
     *
     * @return void
     */
    #[Test]
    #[TestWith([0])]
    #[TestWith([1])]
    #[TestWith(['exception'])]
    public function overlappingNoCacheInvocationsWillKeepTheirOwnConfiguration(int|string $firstResult): void
    {
        $filesystem = new Filesystem();
        $root = sys_get_temp_dir() . '/docs-concurrency-' . bin2hex(random_bytes(8));
        $paths = [];
        $contents = [];
        $fibers = [];

        try {
            foreach (['first', 'second'] as $name) {
                $source = $root . '/' . $name . '/docs';
                $target = $root . '/' . $name . '/output';
                $filesystem->mkdir($source);
                $composer = $this->prophesize(ComposerJsonInterface::class);
                $composer->getName()
                    ->willReturn($name);
                $renderer = $this->prophesize(Environment::class);
                $content = '<config title="' . $name . '" source="' . $source . '" target="' . $target . '" />';
                $contents[$name] = $content;
                $renderer->render('phpdocumentor.xml', Argument::that(
                    static fn(array $context): bool => $name === $context['title']
                        && $target === $context['target']
                        && str_contains($context['guidePath'], $name . '/docs'),
                ))->willReturn($content);
                $builder = $this->prophesize(ProcessBuilderInterface::class);
                $builder->withArgument(Argument::cetera())->willReturn($builder->reveal());
                $builder->withArgument('--config', Argument::type('string'))->will(
                    static function (array $arguments) use (&$paths, $name, $builder): ProcessBuilderInterface {
                        $paths[$name] = $arguments[1];

                        return $builder->reveal();
                    },
                );
                $builder->build(Argument::any())->willReturn($this->process->reveal());
                $queue = $this->prophesize(ProcessQueueInterface::class);
                $queue->add(Argument::cetera())->will(static function (): void {});
                $queue->run(Argument::any())->will(static function () use (
                    &$paths,
                    $name,
                    $content,
                    $firstResult
                ): int {
                    Fiber::suspend();
                    self::assertSame($content, file_get_contents($paths[$name]));

                    if ('first' === $name && 'exception' === $firstResult) {
                        throw new RuntimeException('Renderer failed.');
                    }

                    return 'first' === $name ? $firstResult : DocsCommand::SUCCESS;
                });
                $command = new DocsCommand(
                    $builder->reveal(),
                    $queue->reveal(),
                    $renderer->reveal(),
                    $filesystem,
                    $composer->reveal(),
                    $this->projectCapabilitiesResolver->reveal(),
                );
                $command->getDefinition()
                    ->addOption(new InputOption('no-cache', mode: InputOption::VALUE_NONE));
                $input = new ArrayInput([
                    '--no-cache' => true,
                    '--source' => $source,
                    '--target' => $target,
                ], $command->getDefinition());
                $fibers[$name] = new Fiber(static fn(): int => (new ReflectionMethod($command, 'execute'))->invoke(
                    $command,
                    $input,
                    new NullOutput()
                ));
                $fibers[$name]->start();
            }

            self::assertNotSame($paths['first'], $paths['second']);
            self::assertSame($contents['first'], file_get_contents($paths['first']));
            self::assertSame($contents['second'], file_get_contents($paths['second']));

            try {
                $fibers['first']->resume();
                self::assertSame($firstResult, $fibers['first']->getReturn());
            } catch (RuntimeException $exception) {
                self::assertSame('exception', $firstResult);
                self::assertSame('Renderer failed.', $exception->getMessage());
            }

            self::assertFileDoesNotExist($paths['first']);
            self::assertDirectoryDoesNotExist(\dirname($paths['first']));
            self::assertSame($contents['second'], file_get_contents($paths['second']));
            $fibers['second']->resume();
            self::assertSame(DocsCommand::SUCCESS, $fibers['second']->getReturn());
            self::assertFileDoesNotExist($paths['second']);
            self::assertDirectoryDoesNotExist(\dirname($paths['second']));
        } finally {
            foreach ($paths as $path) {
                $filesystem->remove($path);

                if (\dirname($path) !== sys_get_temp_dir()) {
                    $filesystem->remove(\dirname($path));
                }
            }

            $filesystem->remove($root);
        }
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

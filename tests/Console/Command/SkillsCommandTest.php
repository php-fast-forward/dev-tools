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

use FastForward\DevTools\Console\Command\SkillsCommand;
use FastForward\DevTools\Console\Command\Traits\LogsCommandResults;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\Path\DevToolsPathResolver;
use FastForward\DevTools\Sync\PackagedDirectorySynchronizer;
use FastForward\DevTools\Sync\SynchronizeResult;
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
use Symfony\Component\Filesystem\Exception\IOException;

use function Safe\getcwd;

#[UsesClass(ContainerFactory::class)]
#[UsesClass(DevToolsServiceProvider::class)]
#[UsesClass(DevToolsEnvironment::class)]
#[UsesClass(RuntimeEnvironment::class)]
#[CoversClass(SkillsCommand::class)]
#[UsesClass(DevToolsPathResolver::class)]
#[UsesClass(PackagedDirectorySynchronizer::class)]
#[UsesClass(SynchronizeResult::class)]
#[UsesTrait(LogsCommandResults::class)]
final class SkillsCommandTest extends TestCase
{
    use ProphecyTrait;
    use UsesContainerFactory;

    private ObjectProphecy $synchronizer;

    private ObjectProphecy $filesystem;

    private ObjectProphecy $logger;

    private ObjectProphecy $input;

    private ObjectProphecy $output;

    private SkillsCommand $command;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->synchronizer = $this->prophesize(PackagedDirectorySynchronizer::class);
        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
        $this->setContainerEntry(LoggerInterface::class, $this->logger->reveal());
        $this->input = $this->prophesize(InputInterface::class);

        $this->input->getOption('json')
            ->willReturn(false);
        $this->input->getOption('pretty-json')
            ->willReturn(false);
        $this->output = $this->prophesize(OutputInterface::class);
        $this->filesystem->getAbsolutePath('.agents/skills')
            ->willReturn(getcwd() . '/.agents/skills');
        $this->filesystem->exists('skills.json')
            ->willReturn(false);

        $this->command = new SkillsCommand($this->synchronizer->reveal(), $this->filesystem->reveal());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillFailWhenPackagedSkillsDirectoryDoesNotExist(): void
    {
        $skillsPath = getcwd() . '/.agents/skills';

        $this->filesystem->exists($skillsPath)
            ->willReturn(false);
        $this->synchronizer->synchronize(Argument::cetera())->shouldNotBeCalled();
        $this->logger->log('info', 'Starting skills synchronization...', [
            'input' => $this->input->reveal(),
        ])
            ->shouldBeCalledOnce();
        $this->logger->error(
            'No packaged skills found at: {packaged_skills_path}',
            [
                'input' => $this->input->reveal(),
                'file' => null,
                'line' => null,
                'packaged_skills_path' => $skillsPath,
                'skills_dir' => $skillsPath,
                'directory_created' => false,
            ],
        )->shouldBeCalledOnce();

        self::assertSame(SkillsCommand::FAILURE, $this->invokeExecute());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillCreateSkillsDirectoryWhenItDoesNotExist(): void
    {
        $skillsPath = getcwd() . '/.agents/skills';
        $result = new SynchronizeResult();

        $this->filesystem->exists($skillsPath)
            ->willReturn(true, false);
        $this->filesystem->mkdir($skillsPath)
            ->shouldBeCalledOnce();
        $this->synchronizer->synchronize($skillsPath, $skillsPath, '.agents/skills', [])
            ->willReturn($result)
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Starting skills synchronization...', [
            'input' => $this->input->reveal(),
        ])
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Created .agents/skills directory.', [
            'input' => $this->input->reveal(),
        ])
            ->shouldBeCalledOnce();
        $this->logger->log(
            'info',
            'Skills synchronization completed successfully.',
            [
                'input' => $this->input->reveal(),
                'packaged_skills_path' => $skillsPath,
                'skills_dir' => $skillsPath,
                'directory_created' => true,
            ],
        )->shouldBeCalledOnce();

        self::assertSame(SkillsCommand::SUCCESS, $this->invokeExecute());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeWillReturnFailureWhenSynchronizerFails(): void
    {
        $skillsPath = getcwd() . '/.agents/skills';
        $result = new SynchronizeResult();
        $result->markFailed();

        $this->filesystem->exists($skillsPath)
            ->willReturn(true, true);
        $this->synchronizer->synchronize($skillsPath, $skillsPath, '.agents/skills', [])
            ->willReturn($result)
            ->shouldBeCalledOnce();
        $this->logger->log('info', 'Starting skills synchronization...', [
            'input' => $this->input->reveal(),
        ])
            ->shouldBeCalledOnce();
        $this->logger->error(
            'Skills synchronization failed.',
            [
                'input' => $this->input->reveal(),
                'file' => null,
                'line' => null,
                'packaged_skills_path' => $skillsPath,
                'skills_dir' => $skillsPath,
                'directory_created' => false,
            ],
        )->shouldBeCalledOnce();

        self::assertSame(SkillsCommand::FAILURE, $this->invokeExecute());
    }

    /**
     * @param list<string> $excluded
     */
    #[Test]
    #[TestWith([
        '{"sources":[{"from":"github","package":"php-fast-forward/changelog","ref":"^0.7.1"}]}',
        ['fast-forward-changelog'],
    ])]
    #[TestWith([
        '{"target":"./.agents/skills/","sources":[{"from":"dir"},{"from":"github","package":"php-fast-forward/changelog","skills":["fast-forward-changelog"]}]}',
        ['fast-forward-changelog'],
    ])]
    #[TestWith(['{"target":"other","sources":[{"from":"github","package":"php-fast-forward/changelog"}]}', []])]
    #[TestWith(['{"sources":[{"from":"github","package":"php-fast-forward/changelog","skills":[]}]}', []])]
    #[TestWith(['{"sources":[{"from":"github","package":"php-fast-forward/changelog","host":"other.example"}]}', []])]
    #[TestWith(['{"sources":[{"from":"github","package":"other/changelog"}]}', []])]
    #[TestWith(['{"sources":[{"from":"gitlab","package":"php-fast-forward/changelog"}]}', []])]
    #[TestWith(['{', []])]
    public function executeReservesOnlyTheSelectedChangelogDestination(string $contents, array $excluded): void
    {
        $path = getcwd() . '/.agents/skills';
        $this->filesystem->exists($path)
            ->willReturn(true);
        $this->filesystem->exists('skills.json')
            ->willReturn(true);
        $this->filesystem->readFile('skills.json')
            ->willReturn($contents);
        $this->synchronizer->synchronize($path, $path, '.agents/skills', $excluded)
            ->willReturn(new SynchronizeResult())
            ->shouldBeCalledOnce();

        self::assertSame(SkillsCommand::SUCCESS, $this->invokeExecute());
    }

    /**
     * @return void
     */
    #[Test]
    public function executeStillSynchronizesPackagedSkillsWhenTheManifestCannotBeRead(): void
    {
        $path = getcwd() . '/.agents/skills';
        $this->filesystem->exists($path)
            ->willReturn(true);
        $this->filesystem->exists('skills.json')
            ->willReturn(true);
        $this->filesystem->readFile('skills.json')
            ->willThrow(new IOException('File is a directory.'));
        $this->synchronizer->synchronize($path, $path, '.agents/skills', [])
            ->willReturn(new SynchronizeResult())
            ->shouldBeCalledOnce();

        self::assertSame(SkillsCommand::SUCCESS, $this->invokeExecute());
    }

    /**
     * @return int
     */
    private function invokeExecute(): int
    {
        return (new ReflectionMethod($this->command, 'execute'))
            ->invoke($this->command, $this->input->reveal(), $this->output->reveal());
    }
}

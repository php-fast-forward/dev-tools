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

namespace FastForward\DevTools\Tests\Sync;

use ArrayIterator;
use FastForward\DevTools\Console\Output\GithubActionOutput;
use FastForward\DevTools\Sync\PackagedDirectorySynchronizer;
use FastForward\DevTools\Sync\SynchronizeResult;
use FastForward\DevTools\Filesystem\FinderFactoryInterface;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Psr\Log\LoggerInterface;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

#[CoversClass(PackagedDirectorySynchronizer::class)]
#[UsesClass(GithubActionOutput::class)]
#[UsesClass(SynchronizeResult::class)]
final class PackagedDirectorySynchronizerTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var ObjectProphecy<FilesystemInterface>
     */
    private ObjectProphecy $filesystem;

    /**
     * @var ObjectProphecy<FinderFactoryInterface>
     */
    private ObjectProphecy $finderFactory;

    /**
     * @var ObjectProphecy<Finder>
     */
    private ObjectProphecy $finder;

    /**
     * @var ObjectProphecy<LoggerInterface>
     */
    private ObjectProphecy $logger;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->filesystem = $this->prophesize(FilesystemInterface::class);
        $this->finderFactory = $this->prophesize(FinderFactoryInterface::class);
        $this->finder = $this->prophesize(Finder::class);
        $this->logger = $this->prophesize(LoggerInterface::class);
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWithMissingPackagePathWillReturnFailedResult(): void
    {
        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(false);
        $this->logger->error('No packaged .agents/agents found at: /package/.agents/agents')
            ->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertTrue($result->failed());
        self::assertSame([], $result->getCreatedLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeLeavesReservedEntriesUntouchedAndLinksOtherEntries(): void
    {
        $target = '/consumer/.agents/agents';
        $package = '/package/.agents/agents';
        $this->mockFinder(
            $this->createEntry('reserved', $package . '/reserved'),
            $this->createEntry('other', $package . '/other'),
        );
        $this->filesystem->exists($package)
            ->willReturn(true);
        $this->filesystem->exists($target)
            ->willReturn(true);
        $this->filesystem->exists($target . '/reserved')->shouldNotBeCalled();
        $this->filesystem->remove($target . '/reserved')->shouldNotBeCalled();
        $this->filesystem->exists($target . '/other')->willReturn(false);
        $this->filesystem->getDirectory($target . '/other')->willReturn($target);
        $this->filesystem->makePathRelative($package . '/other', $target)->willReturn(
            '../../../package/.agents/agents/other/'
        );
        $this->filesystem->symlink('../../../package/.agents/agents/other/', $target . '/other')->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize($target, $package, '.agents/agents', ['reserved']);

        self::assertSame(['other'], $result->getCreatedLinks());
        self::assertSame([], $result->getRemovedBrokenLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWithMissingTargetDirWillCreateItAndCreateLinks(): void
    {
        $entryPath = '/package/.agents/agents/issue-editor';
        $relativeEntryPath = '../../../package/.agents/agents/issue-editor';

        $this->mockFinder($this->createEntry('issue-editor', $entryPath));

        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists('/consumer/.agents/agents')
            ->willReturn(false);
        $this->filesystem->mkdir('/consumer/.agents/agents')
            ->shouldBeCalledOnce();
        $this->logger->info('Created .agents/agents directory.')
            ->shouldBeCalledOnce();
        $this->filesystem->exists('/consumer/.agents/agents/issue-editor')
            ->willReturn(false);
        $this->filesystem->getDirectory('/consumer/.agents/agents/issue-editor')
            ->willReturn('/consumer/.agents/agents')
            ->shouldBeCalledOnce();
        $this->filesystem->makePathRelative($entryPath, '/consumer/.agents/agents')
            ->willReturn($relativeEntryPath)
            ->shouldBeCalledOnce();
        $this->filesystem->symlink($relativeEntryPath, '/consumer/.agents/agents/issue-editor')
            ->shouldBeCalledOnce();
        $this->logger->info('Created link: issue-editor -> ' . $relativeEntryPath)->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertFalse($result->failed());
        self::assertSame(['issue-editor'], $result->getCreatedLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWillPreserveExistingValidSymlink(): void
    {
        $entryPath = '/package/.agents/agents/issue-editor';
        $targetLink = '/consumer/.agents/agents/issue-editor';

        $this->mockFinder($this->createEntry('issue-editor', $entryPath));

        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists('/consumer/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists($targetLink)
            ->willReturn(true);
        $this->filesystem->readlink($targetLink)
            ->willReturn($entryPath);
        $this->filesystem->readlink($targetLink, true)
            ->willReturn($entryPath);
        $this->filesystem->exists($entryPath)
            ->willReturn(true);
        $this->logger->notice('Preserved existing link: issue-editor')
            ->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertFalse($result->failed());
        self::assertSame([], $result->getCreatedLinks());
        self::assertSame(['issue-editor'], $result->getPreservedLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWillRepairBrokenSymlink(): void
    {
        $entryPath = '/package/.agents/agents/issue-editor';
        $targetLink = '/consumer/.agents/agents/issue-editor';
        $brokenPath = '/obsolete/.agents/agents/issue-editor';
        $relativeEntryPath = '../../../package/.agents/agents/issue-editor';

        $this->mockFinder($this->createEntry('issue-editor', $entryPath));

        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists('/consumer/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists($targetLink)
            ->willReturn(true);
        $this->filesystem->readlink($targetLink)
            ->willReturn($brokenPath);
        $this->filesystem->readlink($targetLink, true)
            ->willReturn($brokenPath);
        $this->filesystem->exists($brokenPath)
            ->willReturn(false);
        $this->filesystem->remove($targetLink)
            ->shouldBeCalledOnce();
        $this->filesystem->getDirectory($targetLink)
            ->willReturn('/consumer/.agents/agents')
            ->shouldBeCalledOnce();
        $this->filesystem->makePathRelative($entryPath, '/consumer/.agents/agents')
            ->willReturn($relativeEntryPath)
            ->shouldBeCalledOnce();
        $this->filesystem->symlink($relativeEntryPath, $targetLink)
            ->shouldBeCalledOnce();
        $this->logger->notice('Existing link is broken: issue-editor (removing and recreating)')
            ->shouldBeCalledOnce();
        $this->logger->info('Created link: issue-editor -> ' . $relativeEntryPath)
            ->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertFalse($result->failed());
        self::assertSame(['issue-editor'], $result->getCreatedLinks());
        self::assertSame(['issue-editor'], $result->getRemovedBrokenLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWillPreserveExistingNonSymlinkDirectory(): void
    {
        $entryPath = '/package/.agents/agents/issue-editor';
        $targetLink = '/consumer/.agents/agents/issue-editor';

        $this->mockFinder($this->createEntry('issue-editor', $entryPath));

        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists('/consumer/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists($targetLink)
            ->willReturn(true);
        $this->filesystem->readlink($targetLink)
            ->willReturn(null);
        $this->logger->notice(
            'Existing non-symlink found: issue-editor (keeping as is, skipping link creation)'
        )->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertFalse($result->failed());
        self::assertSame([], $result->getCreatedLinks());
        self::assertSame(['issue-editor'], $result->getPreservedLinks());
    }

    /**
     * @return void
     */
    #[Test]
    public function synchronizeWillCreateLinksForTopLevelFiles(): void
    {
        $entryPath = '/package/.agents/agents/issue-editor.md';
        $targetLink = '/consumer/.agents/agents/issue-editor.md';
        $relativeEntryPath = '../../../package/.agents/agents/issue-editor.md';

        $this->mockFinder($this->createEntry('issue-editor.md', $entryPath, false));

        $this->filesystem->exists('/package/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists('/consumer/.agents/agents')
            ->willReturn(true);
        $this->filesystem->exists($targetLink)
            ->willReturn(false);
        $this->filesystem->getDirectory($targetLink)
            ->willReturn('/consumer/.agents/agents')
            ->shouldBeCalledOnce();
        $this->filesystem->makePathRelative($entryPath, '/consumer/.agents/agents')
            ->willReturn($relativeEntryPath . '/')
            ->shouldBeCalledOnce();
        $this->filesystem->symlink($relativeEntryPath, $targetLink)
            ->shouldBeCalledOnce();
        $this->logger->info('Created link: issue-editor.md -> ' . $relativeEntryPath)
            ->shouldBeCalledOnce();

        $result = $this->createSynchronizer()
            ->synchronize('/consumer/.agents/agents', '/package/.agents/agents', '.agents/agents');

        self::assertFalse($result->failed());
        self::assertSame(['issue-editor.md'], $result->getCreatedLinks());
    }

    /**
     * @param SplFileInfo $entries
     *
     * @return void
     */
    private function mockFinder(SplFileInfo ...$entries): void
    {
        $finder = $this->finder->reveal();

        $this->finderFactory->create()
            ->willReturn($finder)
            ->shouldBeCalledOnce();
        $this->finder->in('/package/.agents/agents')
            ->willReturn($finder)
            ->shouldBeCalledOnce();
        $this->finder->depth('== 0')
            ->willReturn($finder)
            ->shouldBeCalledOnce();
        $this->finder->getIterator()
            ->willReturn(new ArrayIterator($entries));
    }

    /**
     * @param string $entryName
     * @param string $sourcePath
     * @param bool $isDirectory
     *
     * @return SplFileInfo
     */
    private function createEntry(string $entryName, string $sourcePath, bool $isDirectory = true): SplFileInfo
    {
        $entry = $this->prophesize(SplFileInfo::class);
        $entry->getFilename()
            ->willReturn($entryName);
        $entry->getRealPath()
            ->willReturn($sourcePath);
        $entry->isDir()
            ->willReturn($isDirectory);

        return $entry->reveal();
    }

    /**
     * @return PackagedDirectorySynchronizer
     */
    private function createSynchronizer(): PackagedDirectorySynchronizer
    {
        return new PackagedDirectorySynchronizer(
            $this->filesystem->reveal(),
            $this->finderFactory->reveal(),
            $this->logger->reveal(),
        );
    }
}

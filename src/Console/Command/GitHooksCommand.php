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

namespace FastForward\DevTools\Console\Command;

use FastForward\DevTools\Console\Command\Traits\LogsCommandResults;
use FastForward\DevTools\Console\Input\HasJsonOption;
use FastForward\DevTools\Filesystem\FinderFactoryInterface;
use FastForward\DevTools\Filesystem\FilesystemInterface;
use FastForward\DevTools\GitHooks\HookContentRenderer;
use FastForward\DevTools\Resource\FileDiff;
use FastForward\DevTools\Resource\FileDiffer;
use Psr\Log\LogLevel;
use RuntimeException;
use Symfony\Component\Config\FileLocatorInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Process\Process;
use Throwable;

use function Safe\fileperms;
use function Safe\rename;
use function Safe\tempnam;

/**
 * Installs packaged Git hooks for the consumer repository.
 */
#[AsCommand(
    name: 'git:hooks',
    description: 'Installs Fast Forward Git hooks.',
    aliases: ['.git/hooks', 'git-hooks'],
)]
final class GitHooksCommand extends Command
{
    use HasJsonOption;
    use LogsCommandResults;

    /**
     * Creates a new GitHooksCommand instance.
     *
     * @param FilesystemInterface $filesystem the filesystem used to copy hooks
     * @param FileLocatorInterface $fileLocator the locator used to find packaged hooks
     * @param FinderFactoryInterface $finderFactory the factory used to create finders for hook files
     * @param HookContentRenderer $hookContentRenderer renders packaged hooks with runtime-specific placeholders
     * @param FileDiffer $fileDiffer the file differ used to summarize synchronization changes
     * @param SymfonyStyle $io the input/output service used to interact with the user
     */
    public function __construct(
        private readonly FilesystemInterface $filesystem,
        private readonly FileLocatorInterface $fileLocator,
        private readonly FinderFactoryInterface $finderFactory,
        private readonly HookContentRenderer $hookContentRenderer,
        private readonly FileDiffer $fileDiffer,
        private readonly SymfonyStyle $io,
    ) {
        parent::__construct();
    }

    /**
     * Configures hook source, target, and initialization options.
     */
    protected function configure(): void
    {
        $this->setHelp('This command copies packaged Git hooks into the current repository.');

        $this->addJsonOption()
            ->addOption(
                name: 'source',
                shortcut: 's',
                mode: InputOption::VALUE_OPTIONAL,
                description: 'Path to the packaged Git hooks directory.',
                default: 'resources/git-hooks',
            )
            ->addOption(
                name: 'target',
                shortcut: 't',
                mode: InputOption::VALUE_OPTIONAL,
                description: 'Path to the target Git hooks directory.',
                default: '.git/hooks',
            )
            ->addOption(
                name: 'no-overwrite',
                mode: InputOption::VALUE_NONE,
                description: 'Do not overwrite existing hook files.',
            )
            ->addOption(
                name: 'dry-run',
                mode: InputOption::VALUE_NONE,
                description: 'Preview Git hook synchronization without copying files.',
            )
            ->addOption(
                name: 'check',
                mode: InputOption::VALUE_NONE,
                description: 'Report Git hook drift and exit non-zero when replacements are required.',
            )
            ->addOption(
                name: 'interactive',
                mode: InputOption::VALUE_NONE,
                description: 'Prompt before replacing drifted Git hooks.',
            );
    }

    /**
     * Copies packaged Git hooks.
     *
     * @param InputInterface $input the command input
     * @param OutputInterface $output the command output
     *
     * @return int the command status code
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sourcePath = $this->fileLocator->locate((string) $input->getOption('source'));
        $projectPath = (string) $this->filesystem->getAbsolutePath('.');
        $targetPath = (string) $this->filesystem->getAbsolutePath((string) $input->getOption('target'));
        $overwrite = ! $input->getOption('no-overwrite');
        $dryRun = (bool) $input->getOption('dry-run');
        $check = (bool) $input->getOption('check');
        $interactive = (bool) $input->getOption('interactive');

        $hooksPath = new Process(['git', 'config', '--path', '--get', 'core.hooksPath'], $projectPath);
        $hooksPathStatus = $hooksPath->run();

        if (0 === $hooksPathStatus) {
            $customPath = rtrim($hooksPath->getOutput(), "\r\n");

            $context = [
                'hooks_path' => $customPath,
                'preserved_hooks' => ['pre-commit', 'commit-msg'],
            ];
            $message = 'Preserved pre-commit and commit-msg: Git uses custom core.hooksPath {hooks_path}.';

            return $check ? $this->failure($message, $input, $context) : $this->success($message, $input, $context);
        }

        if (1 !== $hooksPathStatus) {
            return $this->failure('Could not determine whether Git uses a custom core.hooksPath.', $input);
        }

        $files = $this->finderFactory
            ->create()
            ->files()
            ->in($sourcePath)
            ->sortByName();

        $checkFailure = false;
        $installFailure = false;
        $managedUpdates = [];
        $preservedHooks = [];

        foreach ($files as $file) {
            $sourcePath = $file->getRealPath();
            $sourceContents = $this->filesystem->readFile($sourcePath);
            $renderedSourceContents = $this->hookContentRenderer->render($sourceContents);
            $hookPath = Path::join($targetPath, $file->getRelativePathname());

            $hookName = $file->getRelativePathname();
            $managed = $this->hookContentRenderer->isManagedHook($hookName);
            $existingContents = null;
            $modeDrift = false;

            if ($managed && ($this->filesystem->exists($hookPath) || is_link($hookPath))) {
                try {
                    $existingContents = is_file($hookPath) && ! is_link($hookPath)
                        ? $this->filesystem->readFile($hookPath)
                        : null;
                } catch (Throwable) {
                    // An unreadable hook cannot be attributed to DevTools.
                }
                $current = $existingContents === $renderedSourceContents;
                $modeDrift = $current && ! is_executable($hookPath);
                if ($current && ! $modeDrift) {
                    continue;
                }

                if (! $overwrite || null === $existingContents
                    || (! $current && ! $this->hookContentRenderer->ownsLegacyHook($hookName, $existingContents))
                ) {
                    $reason = $overwrite ? 'ownership could not be verified' : '--no-overwrite was requested';
                    $preservedHooks[$hookPath] = $reason;
                    $this->log(
                        'Preserved {hook_path}: {reason}.',
                        $input,
                        [
                            'hook_path' => $hookPath,
                            'reason' => $reason,
                        ],
                        LogLevel::NOTICE,
                    );
                    $checkFailure = $checkFailure || $check;

                    continue;
                }
            }

            if (($dryRun || $check) && ! $this->filesystem->exists($hookPath)) {
                $this->log(
                    'Git hook {hook_path} is missing and would be installed.',
                    $input,
                    [
                        'hook_name' => $file->getFilename(),
                        'hook_path' => $hookPath,
                    ],
                    LogLevel::NOTICE,
                );
                $checkFailure = $checkFailure || $check;

                continue;
            }

            if (! $overwrite && ! $dryRun && ! $check && ! $interactive && $this->filesystem->exists($hookPath)) {
                $this->log(
                    'Skipped existing {hook_name} hook.',
                    $input,
                    [
                        'hook_name' => $file->getFilename(),
                        'hook_path' => $hookPath,
                    ],
                    LogLevel::NOTICE,
                );

                continue;
            }

            if (($overwrite || $dryRun || $check || $interactive) && $this->filesystem->exists($hookPath)) {
                $comparison = $sourceContents === $renderedSourceContents
                    ? $this->fileDiffer->diff($sourcePath, $hookPath)
                    : $this->compareRenderedHookContents($sourcePath, $hookPath, $renderedSourceContents);

                if (! $managed) {
                    $modeDrift = '\\' !== \DIRECTORY_SEPARATOR
                        && $comparison->isUnchanged()
                        && is_file($hookPath)
                        && ! is_link($hookPath)
                        && ! is_executable($hookPath);
                }

                $this->log(
                    $modeDrift ? 'Git hook {hook_path} requires executable permissions.' : $comparison->getSummary(),
                    $input,
                    [
                        'hook_name' => $file->getFilename(),
                        'hook_path' => $hookPath,
                    ],
                    LogLevel::NOTICE,
                );

                if ($comparison->isChanged()) {
                    $consoleDiff = $this->fileDiffer->formatForConsole($comparison->getDiff(), $output->isDecorated());

                    if (null !== $consoleDiff) {
                        $this->log(
                            $consoleDiff,
                            $input,
                            [
                                'hook_name' => $file->getFilename(),
                                'hook_path' => $hookPath,
                                'diff' => $comparison->getDiff(),
                            ],
                            LogLevel::NOTICE,
                        );
                    }
                }

                if ($comparison->isUnchanged() && ! $modeDrift) {
                    continue;
                }

                if ($check) {
                    $checkFailure = true;

                    continue;
                }

                if ($dryRun) {
                    continue;
                }

                if ($interactive && $input->isInteractive() && ! $this->shouldReplaceHook($hookPath)) {
                    $this->log(
                        'Skipped replacing {hook_path}.',
                        $input,
                        [
                            'hook_name' => $file->getFilename(),
                            'hook_path' => $hookPath,
                        ],
                        LogLevel::NOTICE,
                    );

                    continue;
                }
            }

            if ($managed) {
                $managedUpdates[$hookPath] = [$renderedSourceContents, $existingContents];
                continue;
            }

            if (! $this->installHook(
                $sourcePath,
                $hookPath,
                $overwrite || $interactive,
                $input,
                $sourceContents === $renderedSourceContents ? null : $renderedSourceContents,
            )) {
                $installFailure = true;

                continue;
            }

            $this->success(
                'Installed {hook_name} hook.',
                $input,
                [
                    'hook_name' => $file->getFilename(),
                    'hook_path' => $hookPath,
                ],
            );
        }

        if ([] !== $managedUpdates && ! $installFailure) {
            $installFailure = ! $this->installManagedHooks($targetPath, $managedUpdates, $input);
        }

        $context = [
            'target' => $targetPath,
        ];
        if ([] !== $preservedHooks) {
            $context['preserved_hooks'] = $preservedHooks;
        }

        if ($checkFailure) {
            return $this->failure(
                'One or more Git hooks require synchronization updates.',
                $input,
                $context,
                $targetPath,
            );
        }

        if ($installFailure) {
            return $this->failure(
                'One or more Git hooks could not be installed automatically.',
                $input,
                $context,
                $targetPath,
            );
        }

        return $this->success('Git hook synchronization completed successfully.', $input, $context);
    }

    /**
     * Stages both hooks before replacing either and restores previous files if replacement fails.
     *
     * @param array<string, array{string, ?string}> $updates
     * @param string $targetPath
     * @param InputInterface $input
     */
    private function installManagedHooks(string $targetPath, array $updates, InputInterface $input): bool
    {
        $staged = [];
        $backups = [];
        $installed = [];

        try {
            if (is_link($targetPath)) {
                throw new RuntimeException('The hook directory is a symbolic link.');
            }

            $this->filesystem->mkdir($targetPath);

            foreach ($updates as $path => [$replacement, $previous]) {
                if (is_link($path) || (null === $previous
                    ? $this->filesystem->exists($path)
                    : $this->filesystem->readFile($path) !== $previous)
                ) {
                    throw new RuntimeException('The hook changed while preparing installation: ' . $path);
                }

                $staged[$path] = tempnam($targetPath, '.dev-tools-hook-');
                $this->filesystem->dumpFile($staged[$path], $replacement);
                $this->filesystem->chmod($staged[$path], 0o755);

                if (null !== $previous) {
                    $backups[$path] = tempnam($targetPath, '.dev-tools-backup-');
                    $this->filesystem->dumpFile($backups[$path], $previous);
                    $this->filesystem->chmod($backups[$path], fileperms($path) & 0o777);
                }
            }

            foreach ($staged as $path => $temporaryFile) {
                clearstatcache(true, $path);
                $previous = $updates[$path][1];
                if (is_link($path) || (null === $previous
                    ? $this->filesystem->exists($path)
                    : $this->filesystem->readFile($path) !== $previous)
                ) {
                    throw new RuntimeException('The hook changed before replacement: ' . $path);
                }
                rename($temporaryFile, $path);
                $installed[] = $path;
            }
        } catch (Throwable $exception) {
            foreach (array_reverse($installed) as $path) {
                try {
                    if (isset($backups[$path])) {
                        rename($backups[$path], $path);
                    } else {
                        $this->filesystem->remove($path);
                    }
                } catch (Throwable $rollbackException) {
                    $backup = $backups[$path] ?? null;
                    unset($backups[$path]);
                    $this->failure(
                        'Could not restore {path}: {error}',
                        $input,
                        [
                            'path' => $path,
                            'error' => $rollbackException->getMessage(),
                            'backup' => $backup,
                        ],
                    );
                }
            }

            $this->failure('Could not install managed Git hooks: {error}', $input, [
                'error' => $exception->getMessage(),
            ]);

            return false;
        } finally {
            $this->filesystem->remove([...array_values($staged), ...array_values($backups)]);
        }

        foreach ($installed as $path) {
            $this->success(
                'Installed {hook_name} hook.',
                $input,
                [
                    'hook_name' => $this->filesystem->getBasename($path),
                    'hook_path' => $path,
                ],
            );
        }

        return true;
    }

    /**
     * Prompts whether a drifted hook should be replaced.
     *
     * @param string $hookPath the hook path that would be replaced
     *
     * @return bool true when the replacement SHOULD proceed
     */
    private function shouldReplaceHook(string $hookPath): bool
    {
        $confirmation = new ConfirmationQuestion(
            \sprintf('Replace drifted Git hook %s? [y/N] ', $hookPath),
            false,
        );

        return $this->io->askQuestion($confirmation);
    }

    /**
     * Installs a single hook and rewrites drifted targets defensively.
     *
     * @param string $sourcePath the packaged hook path
     * @param string $hookPath the target repository hook path
     * @param bool $replaceExisting whether an existing hook SHOULD be removed first
     * @param InputInterface $input the originating command input
     * @param string|null $renderedContents optional rendered hook contents that SHOULD be written instead of copied
     *
     * @return bool true when the hook was installed successfully
     */
    private function installHook(
        string $sourcePath,
        string $hookPath,
        bool $replaceExisting,
        InputInterface $input,
        ?string $renderedContents = null,
    ): bool {
        try {
            if ($replaceExisting && $this->filesystem->exists($hookPath)) {
                $this->filesystem->remove($hookPath);
            }

            if (null === $renderedContents) {
                $this->filesystem->copy($sourcePath, $hookPath, false);
            } else {
                $this->filesystem->dumpFile($hookPath, $renderedContents);
            }

            $this->filesystem->chmod(files: $hookPath, mode: 0o755);

            return true;
        } catch (IOExceptionInterface $ioException) {
            $this->failure(
                'Failed to install {hook_name} hook automatically. Remove or unlock {hook_path} and rerun git-hooks.',
                $input,
                [
                    'hook_name' => $this->filesystem->getBasename($hookPath),
                    'hook_path' => $hookPath,
                    'error' => $ioException->getMessage(),
                ],
                $ioException->getPath() ?? $hookPath,
            );

            return false;
        }
    }

    /**
     * Compares rendered hook contents with an existing installed hook.
     *
     * @param string $sourcePath the packaged hook source path
     * @param string $hookPath the target installed hook path
     * @param string $renderedContents the rendered hook contents
     *
     * @return FileDiff the rendered comparison result
     */
    private function compareRenderedHookContents(
        string $sourcePath,
        string $hookPath,
        string $renderedContents
    ): FileDiff {
        try {
            $targetContents = $this->filesystem->readFile($hookPath);
        } catch (Throwable) {
            return new FileDiff(
                FileDiff::STATUS_UNREADABLE,
                \sprintf(
                    'Target %s will be overwritten from %s, but the existing or source content could not be read.',
                    $hookPath,
                    $sourcePath,
                ),
            );
        }

        return $this->fileDiffer->diffContents(
            $sourcePath,
            $hookPath,
            $renderedContents,
            $targetContents,
            \sprintf('Overwriting resource %s from %s.', $hookPath, $sourcePath),
        );
    }
}

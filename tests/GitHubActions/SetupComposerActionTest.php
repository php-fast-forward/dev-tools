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

namespace FastForward\DevTools\Tests\GitHubActions;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

use function Safe\chmod;
use function Safe\file_get_contents;
use function Safe\file_put_contents;
use function Safe\hash_file;
use function Safe\json_encode;
use function Safe\mkdir;
use function Safe\realpath;

#[CoversNothing]
final class SetupComposerActionTest extends TestCase
{
    private const string ACTION_PATH = __DIR__ . '/../../.github/actions/php/setup-composer';

    private string $workspace;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/setup-composer-action-test-' . bin2hex(random_bytes(4));
        mkdir($this->workspace, 0o777, true);
        $this->workspace = realpath($this->workspace);
    }

    /**
     * @return void
     */
    protected function tearDown(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove($this->workspace);
    }

    /**
     * @return void
     */
    #[Test]
    public function detectRuntimeWillUseTheWorkspaceRootForDevToolsSelfTests(): void
    {
        $this->createRuntime($this->workspace);
        $process = $this->runScript('detect-dev-tools-runtime.sh', [
            'GITHUB_REPOSITORY' => 'php-fast-forward/dev-tools',
        ]);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $outputs = $this->readValues('output');
        self::assertSame('local', $outputs['source']);
        self::assertSame($this->workspace . '/bin/dev-tools', $outputs['binary']);
        self::assertSame($this->workspace . '/vendor/autoload.php', $outputs['autoload']);
    }

    /**
     * @return void
     */
    #[Test]
    public function detectRuntimeWillIgnoreConsumerInstalledDevToolsAndWorkflowSource(): void
    {
        $this->createRuntime($this->workspace, 'example/consumer');
        $this->createRuntime($this->workspace . '/vendor/fast-forward/dev-tools');
        $this->createRuntime($this->workspace . '/.dev-tools-actions');
        $process = $this->runScript('detect-dev-tools-runtime.sh');
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        self::assertSame('phar', $this->readValues('output')['source']);
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerRuntimeWillUseVerifiedPharAndPreserveArguments(): void
    {
        $digest = $this->createPharFixture();
        $process = $this->runScript('expose-dev-tools-runtime.sh', [
            'INPUT_DEV_TOOLS_VERSION' => '2.0.1',
            'INPUT_DEV_TOOLS_SHA256' => strtoupper($digest),
        ]);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $outputs = $this->readValues('output');
        $environment = $this->readValues('env');

        self::assertSame('phar', $outputs['source']);
        self::assertSame($digest, hash_file('sha256', $outputs['binary']));
        self::assertFileExists($outputs['autoload']);
        self::assertSame($outputs['autoload'], $environment['DEV_TOOLS_AUTOLOAD']);
        self::assertSame($outputs['autoload'], $environment['DEV_TOOLS_AUTO_RESOLVE_AUTOLOAD']);
        self::assertSame($outputs['binary'], $environment['DEV_TOOLS_BINARY']);
        self::assertSame('phar', $environment['DEV_TOOLS_RUNTIME_SOURCE']);
        self::assertStringContainsString(
            $this->workspace . '/dev-tools-runtime/bin',
            file_get_contents($this->workspace . '/path')
        );

        $command = new Process([$outputs['command'], 'wiki', '--target=directory with spaces'], $this->workspace);
        $command->mustRun();
        self::assertSame("wiki\n--target=directory with spaces\n", $command->getOutput());
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerRuntimeWillRejectMismatchedDigestBeforeExecutingPhar(): void
    {
        $digest = $this->createPharFixture();
        file_put_contents(
            $this->workspace . '/.dev-tools-actions/dist/dev-tools',
            "<?php file_put_contents('executed', 'yes');"
        );

        $process = $this->runScript('expose-dev-tools-runtime.sh', [
            'INPUT_DEV_TOOLS_VERSION' => '2.0.1',
            'INPUT_DEV_TOOLS_SHA256' => $digest,
        ]);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('SHA-256 does not match the trusted digest', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->workspace . '/executed');
        self::assertFileDoesNotExist($this->workspace . '/env');
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerRuntimeWillRejectMissingAutoload(): void
    {
        $process = $this->runScript('expose-dev-tools-runtime.sh', [
            'INPUT_DEV_TOOLS_VERSION' => '2.0.1',
            'INPUT_DEV_TOOLS_SHA256' => $this->createPharFixture('<?php exit(0);'),
        ]);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('autoload file was not found', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->workspace . '/env');
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerRuntimeWillRejectFloatingVersions(): void
    {
        $process = $this->runScript('expose-dev-tools-runtime.sh', [
            'INPUT_DEV_TOOLS_VERSION' => 'dev-main',
            'INPUT_DEV_TOOLS_SHA256' => $this->createPharFixture(),
        ]);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('must be an exact published version', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->workspace . '/env');
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerRuntimeWillRequireAnExplicitTrustedDigest(): void
    {
        $this->createPharFixture();

        $process = $this->runScript('expose-dev-tools-runtime.sh', [
            'INPUT_DEV_TOOLS_VERSION' => '2.0.1',
        ]);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('must be the trusted SHA-256', $process->getErrorOutput());
        self::assertFileDoesNotExist($this->workspace . '/env');
    }

    /**
     * @param string $root
     * @param string $name
     *
     * @return void
     */
    private function createRuntime(string $root, string $name = 'fast-forward/dev-tools'): void
    {
        mkdir($root . '/bin', 0o777, true);
        mkdir($root . '/vendor', 0o777, true);
        file_put_contents($root . '/composer.json', json_encode([
            'name' => $name,
        ]));
        file_put_contents($root . '/vendor/autoload.php', '<?php');
        file_put_contents($root . '/bin/dev-tools', "#!/usr/bin/env bash\nprintf '%s\\n' \"\$@\"\n");
        chmod($root . '/bin/dev-tools', 0o755);
    }

    /**
     * @param string|null $contents
     *
     * @return string
     */
    private function createPharFixture(?string $contents = null): string
    {
        $root = $this->workspace . '/.dev-tools-actions/dist';
        mkdir($root, 0o755, true);
        $path = $root . '/dev-tools';
        file_put_contents(
            $path,
            $contents ?? <<<'PHP'
                #!/usr/bin/env php
                <?php

                if ('--extract-runtime' === $argv[1]) {
                    mkdir($argv[2] . '/vendor', 0700, true);
                    file_put_contents($argv[2] . '/vendor/autoload.php', '<?php');
                    exit(0);
                }

                echo implode(PHP_EOL, array_slice($argv, 1)), PHP_EOL;
                PHP
        );

        return hash_file('sha256', $path);
    }

    /**
     * @param array<string, string> $environment
     * @param string $script
     */
    private function runScript(string $script, array $environment = []): Process
    {
        $process = new Process(['bash', self::ACTION_PATH . '/' . $script], $this->workspace, $environment + [
            'GITHUB_OUTPUT' => $this->workspace . '/output',
            'GITHUB_ENV' => $this->workspace . '/env',
            'GITHUB_PATH' => $this->workspace . '/path',
            'RUNNER_TEMP' => $this->workspace,
            'GITHUB_REPOSITORY' => 'example/consumer',
            'INPUT_DEV_TOOLS_SHA256' => '',
        ]);
        $process->run();

        return $process;
    }

    /**
     * @param string $file
     *
     * @return array<string, string>
     */
    private function readValues(string $file): array
    {
        $values = [];
        foreach (array_filter(explode("\n", trim(file_get_contents($this->workspace . '/' . $file)))) as $line) {
            [$key, $value] = explode('=', $line, 2);
            $values[$key] = $value;
        }

        return $values;
    }
}

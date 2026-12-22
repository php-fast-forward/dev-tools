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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

use function Safe\proc_close;
use function Safe\fclose;
use function Safe\fwrite;
use function Safe\proc_open;
use function Safe\stream_get_contents;

#[CoversNothing]
final class PendingTestStatusWorkflowTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidRuns(): iterable
    {
        yield 'wrong ID' => [[
            'id' => 8,
        ], 'Workflow run ID does not match the current run.'];
        yield 'missing ID' => [[
            'id' => null,
        ], 'Workflow run ID does not match the current run.'];
        yield 'wrong repository' => [[
            'repository' => [
                'full_name' => 'other/repo',
            ],
        ], 'Workflow repository does not match the current repository.'];
        yield 'missing repository' => [[
            'repository' => null,
        ], 'Workflow repository does not match the current repository.'];
        yield 'string attempt' => [[
            'run_attempt' => '1',
        ], 'Workflow run attempt is not an integer.'];
        yield 'missing attempt' => [[
            'run_attempt' => null,
        ], 'Workflow run attempt is not an integer.'];
        yield 'different attempt' => [[
            'run_attempt' => 2,
        ], 'Workflow run attempt does not match the current attempt.'];
        foreach (['completed', 'cancelled', null, "untrusted\nTOKEN_MARKER"] as $status) {
            yield 'status ' . ($status ?? 'missing') => [[
                'status' => $status,
            ], 'Workflow run status is not in_progress.'];
        }
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('invalidRuns')]
    public function pendingPublisherWillExplainEachRejectedRunWithoutWriting(array $overrides, string $diagnostic): void
    {
        [$code, $output] = $this->executePublisher($overrides);

        self::assertNotSame(0, $code);
        self::assertStringContainsString($diagnostic, $output);
        self::assertStringNotContainsString('STATUS_WRITE', $output);
        self::assertStringNotContainsString('TOKEN_MARKER', $output);
    }

    /**
     * @return void
     */
    #[Test]
    public function pendingPublisherWillKeepTheValidRunPublishingPath(): void
    {
        [$code, $output] = $this->executePublisher([]);

        self::assertSame(0, $code, $output);
        self::assertSame(3, substr_count($output, 'STATUS_WRITE'));
        foreach (['8.3', '8.4', '8.5'] as $version) {
            $expected = [
                '--method', 'POST', 'repos/example/repo/statuses/' . str_repeat('a', 40),
                '-f', 'state=pending',
                '-f', "context=Run Tests ({$version})",
                '-f', "description=PHP {$version} matrix job is pending for attempt 1.",
                '-f', 'target_url=https://github.com/example/repo/actions/runs/7',
            ];
            self::assertStringContainsString(var_export($expected, true), $output);
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function pendingPublisherWaitsForTheSameRunAndAttemptToStart(): void
    {
        [$code, $output] = $this->executePublisher([
            'status' => 'queued',
        ], [[
            'status' => 'in_progress',
        ]]);

        self::assertSame(0, $code, $output);
        self::assertSame(2, substr_count($output, 'RUN_READ'));
        self::assertSame(3, substr_count($output, 'STATUS_WRITE'));
        self::assertLessThan(strpos($output, 'STATUS_WRITE'), strrpos($output, 'RUN_READ'));
    }

    /**
     * @return void
     */
    #[Test]
    public function pendingPublisherStopsAfterEightSnapshotsWithoutWrites(): void
    {
        [$code, $output] = $this->executePublisher([
            'status' => 'queued',
        ]);

        self::assertNotSame(0, $code);
        self::assertSame(8, substr_count($output, 'RUN_READ'));
        self::assertStringNotContainsString('STATUS_WRITE', $output);
    }

    /**
     * @return void
     */
    #[Test]
    public function pendingPublisherRejectsASupersedingAttemptDuringPolling(): void
    {
        [$code, $output] = $this->executePublisher([
            'status' => 'queued',
        ], [[
            'run_attempt' => 2,
        ]]);

        self::assertNotSame(0, $code);
        self::assertSame(2, substr_count($output, 'RUN_READ'));
        self::assertStringNotContainsString('STATUS_WRITE', $output);
    }

    /**
     * Execute the actual embedded program with only its GitHub transport substituted.
     *
     * @param array<string, mixed> $overrides
     * @param list<array<string, mixed>> $subsequent
     *
     * @return array{int, string}
     */
    private function executePublisher(array $overrides, array $subsequent = []): array
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/tests.yml');
        $shell = $workflow['jobs']['publish_pending_statuses']['steps'][0]['run'];
        self::assertIsString($shell);
        $program = substr($shell, strpos($shell, '<?php'));
        $program = substr($program, 0, strrpos($program, 'PHP'));

        $start = strpos($program, 'function githubApi(');
        $end = strpos($program, '$repository = getenv');
        self::assertIsInt($start);
        self::assertIsInt($end);
        $default = [
            'id' => 7,
            'repository' => [
                'full_name' => 'example/repo',
            ],
            'run_attempt' => 1,
            'status' => 'in_progress',
        ];
        $snapshots = [$overrides, ...$subsequent];
        $runs = array_map(static fn(array $snapshot): array => array_replace($default, $snapshot), $snapshots);
        $transport = 'function sleep(int $seconds): int { return 0; }' . "\n"
            . 'function githubApi(array $arguments): array {'
            . 'if ($arguments[0] === "--method") { echo "STATUS_WRITE\\n" . var_export($arguments, true) . "\\n"; return []; }'
            . 'static $poll = 0; echo "RUN_READ\\n"; $runs = ' . var_export($runs, true) . ';'
            . 'return $runs[min($poll++, count($runs) - 1)]; }' . "\n";
        $program = substr($program, 0, $start) . $transport . substr($program, $end);
        $process = proc_open(
            escapeshellarg(\PHP_BINARY) . ' -d disable_functions=sleep',
            [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]],
            $pipes,
            null,
            array_merge(getenv(), [
                'GITHUB_REPOSITORY' => 'example/repo',
                'GITHUB_RUN_ID' => '7',
                'GITHUB_RUN_ATTEMPT' => '1',
                'TARGET_SHA' => str_repeat('a', 40),
                'TARGET_URL' => 'https://github.com/example/repo/actions/runs/7',
                'TEST_MATRIX' => '{"php-version":["8.3","8.4","8.5"]}',
            ])
        );
        self::assertIsResource($process);
        fwrite($pipes[0], $program);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertIsString($output);

        return [proc_close($process), $output];
    }
}

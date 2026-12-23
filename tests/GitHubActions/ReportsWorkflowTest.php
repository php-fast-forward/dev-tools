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
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
final class ReportsWorkflowTest extends TestCase
{
    /**
     * @return void
     */
    #[Test]
    public function nativeReportsWillResolveOneSelectedTemplateForVersionAndAssetVerification(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports-native.yml');
        $steps = $workflow['jobs']['reports']['steps'];
        $wrapper = Yaml::parseFile(__DIR__ . '/../../resources/github-actions-optional/reports-native.yml');
        $job = $wrapper['jobs']['reports'];
        $setup = $this->findStep($steps, 'Setup PHP and plugin-free dependencies');

        self::assertStringEndsWith('@v' . $job['with']['dev-tools-version'], $job['uses']);
        self::assertSame('${{ vars.DEV_TOOLS_SHA256 }}', $job['with']['dev-tools-sha256']);
        self::assertSame('${{ inputs.dev-tools-sha256 }}', $setup['with']['dev-tools-sha256']);

        self::assertStringContainsString(
            'resolve-report-template.php',
            $this->findStep($steps, 'Verify selected template version')['run'],
        );
        self::assertStringContainsString(
            "getenv('DEV_TOOLS_REPORTS_TEMPLATE')",
            $this->findStep($steps, 'Verify generated identity assets')['run'],
        );
        self::assertSame(
            './.dev-tools-actions/.github/actions/php/setup-phpdoc',
            $this->findStep($steps, 'Install signed documentation generator in isolation')['uses'],
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function consumerWrappersWillPinWorkflowAndRuntimeToTheSameRelease(): void
    {
        foreach (['tests', 'reports', 'wiki', 'auto-assign', 'label-sync', 'review'] as $name) {
            $workflow = Yaml::parseFile(__DIR__ . '/../../resources/github-actions/' . $name . '.yml');
            foreach ($workflow['jobs'] as $job) {
                if (! isset($job['uses']) || ! str_starts_with($job['uses'], 'php-fast-forward/dev-tools/')) {
                    continue;
                }

                self::assertStringEndsWith('@v2.0.0', $job['uses']);
                if (\in_array($name, ['tests', 'reports', 'wiki'], true)) {
                    self::assertSame('2.0.0', $job['with']['dev-tools-version']);
                    self::assertSame('${{ vars.DEV_TOOLS_SHA256 }}', $job['with']['dev-tools-sha256']);
                }
            }
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function reportsWillRetainThePublisherRevisionWhenVerificationIsRerun(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');
        self::assertSame(
            '${{ steps.publication.outputs.revision }}',
            $workflow['jobs']['reports']['outputs']['publication_revision'] ?? null,
        );
        self::assertSame(
            'publication',
            $this->findStep($workflow['jobs']['reports']['steps'], 'Mark report publication')['id'] ?? null,
        );
        foreach (['verify_main_reports', 'verify_preview_reports'] as $job) {
            self::assertSame('reports', $workflow['jobs'][$job]['needs']);
            self::assertSame(
                '${{ needs.reports.outputs.publication_revision }}',
                $this->findVerifyDeploymentStep($workflow['jobs'][$job]['steps'])['with']['expected-revision'] ?? null,
            );
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function reportsWorkflowWillDetectGeneratedReportSurfaces(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');
        $steps = $workflow['jobs']['reports']['steps'] ?? null;

        self::assertIsArray($steps);
        self::assertSame(
            'detect_reports',
            $this->findStep($steps, 'Detect generated report surfaces')['id'] ?? null,
        );
        self::assertSame(
            '${{ steps.detect_reports.outputs.docs_generated }}',
            $workflow['jobs']['reports']['outputs']['docs_generated'] ?? null,
        );
        self::assertSame(
            '${{ steps.detect_reports.outputs.coverage_generated }}',
            $workflow['jobs']['reports']['outputs']['coverage_generated'] ?? null,
        );
        self::assertSame(
            '${{ steps.detect_reports.outputs.metrics_generated }}',
            $workflow['jobs']['reports']['outputs']['metrics_generated'] ?? null,
        );
        self::assertSame(
            '${{ steps.detect_reports.outputs.any_generated }}',
            $workflow['jobs']['reports']['outputs']['any_generated'] ?? null,
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function allPagesWritersWillWaitForTheSameBranch(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');

        self::assertStringEndsWith("|| 'reports-pages' }}", $workflow['concurrency']['group']);

        foreach (['reports', 'cleanup_preview', 'cleanup_orphaned_previews'] as $job) {
            self::assertSame(
                [
                    'group' => 'reports-pages-writer',
                    'queue' => 'max',
                ],
                $workflow['jobs'][$job]['concurrency'] ?? null,
                $job,
            );
        }
    }

    /**
     * @return void
     */
    #[Test]
    public function reportsWorkflowWillOnlyVerifyGeneratedArtifacts(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');
        $mainSteps = $workflow['jobs']['verify_main_reports']['steps'] ?? null;
        $previewSteps = $workflow['jobs']['verify_preview_reports']['steps'] ?? null;

        self::assertIsArray($mainSteps);
        self::assertIsArray($previewSteps);
        self::assertSame('build_checks', $this->findStep($mainSteps, 'Build deployment checks')['id'] ?? null);
        self::assertSame(
            "steps.build_checks.outputs.has_checks == 'true'",
            $this->findVerifyDeploymentStep($mainSteps)['if'] ?? null,
        );
        self::assertSame(
            '${{ steps.build_checks.outputs.checks }}',
            $this->findVerifyDeploymentStep($mainSteps)['with']['checks'] ?? null,
        );
        self::assertSame(
            '${{ steps.build_checks.outputs.checks }}',
            $this->findVerifyDeploymentStep($previewSteps)['with']['checks'] ?? null,
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function reportsWorkflowWillOnlyCommentAndSummarizeGeneratedArtifacts(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');
        $commentSteps = $workflow['jobs']['comment_preview']['steps'] ?? null;
        $summarySteps = $workflow['jobs']['summarize']['steps'] ?? null;

        self::assertIsArray($commentSteps);
        self::assertIsArray($summarySteps);
        self::assertSame('build_comment', $this->findStep($commentSteps, 'Build preview comment')['id'] ?? null);
        self::assertSame(
            "steps.build_comment.outputs.has_links == 'true'",
            $this->findStep($commentSteps, 'Comment preview URLs on pull request')['if'] ?? null,
        );
        self::assertSame(
            '${{ steps.build_comment.outputs.message }}',
            $this->findStep($commentSteps, 'Comment preview URLs on pull request')['with']['message'] ?? null,
        );
        self::assertStringContainsString(
            'if [ "${DOCS_GENERATED}" = \'true\' ]; then',
            (string) ($this->findStep($summarySteps, null, 'build_summary')['run'] ?? ''),
        );
        self::assertStringContainsString(
            'if [ "${COVERAGE_GENERATED}" = \'true\' ]; then',
            (string) ($this->findStep($summarySteps, null, 'build_summary')['run'] ?? ''),
        );
        self::assertStringContainsString(
            'if [ "${METRICS_GENERATED}" = \'true\' ]; then',
            (string) ($this->findStep($summarySteps, null, 'build_summary')['run'] ?? ''),
        );
    }

    /**
     * @return void
     */
    #[Test]
    public function reportsWorkflowWillUploadForkReportsAndPublishSameRepositoryPreviews(): void
    {
        $workflow = Yaml::parseFile(__DIR__ . '/../../.github/workflows/reports.yml');
        $steps = $workflow['jobs']['reports']['steps'];
        $upload = $this->findStep($steps, 'Upload fork PR reports');

        self::assertSame(
            "github.event_name == 'pull_request' && github.event.pull_request.head.repo.full_name != github.repository",
            $upload['if'] ?? null,
        );
        self::assertStringStartsWith('actions/upload-artifact@', (string) ($upload['uses'] ?? ''));
        self::assertSame('${{ env.REPORTS_TARGET }}/', $upload['with']['path'] ?? null);
        self::assertTrue($upload['with']['include-hidden-files'] ?? false);
        self::assertSame(
            '${{ steps.upload_fork_reports.outputs.artifact-url }}',
            $workflow['jobs']['reports']['outputs']['preview_artifact_url'] ?? null,
        );

        $sameRepository = 'github.event.pull_request.head.repo.full_name == github.repository';
        self::assertSame(
            "github.event_name == 'pull_request' && " . $sameRepository,
            $this->findStep($steps, 'Deploy PR preview')['if'] ?? null,
        );
        self::assertSame(
            "github.event_name == 'push' || github.event_name == 'workflow_dispatch'",
            $this->findStep($steps, 'Deploy main reports')['if'] ?? null,
        );
        self::assertSame(
            "github.event_name == 'pull_request' && github.event.action != 'closed' && " . $sameRepository,
            $workflow['jobs']['verify_preview_reports']['if'] ?? null,
        );
        self::assertSame(
            "github.event_name == 'pull_request' && github.event.action != 'closed' && " . $sameRepository,
            $workflow['jobs']['comment_preview']['if'] ?? null,
        );
        self::assertSame(
            "github.event_name == 'pull_request' && github.event.action == 'closed' && " . $sameRepository,
            $workflow['jobs']['cleanup_preview']['if'] ?? null,
        );
    }

    /**
     * @param array<int, mixed> $steps
     * @param string|null $name
     * @param string|null $id
     *
     * @return array<string, mixed>
     */
    private function findStep(array $steps, ?string $name = null, ?string $id = null): array
    {
        foreach ($steps as $step) {
            if (! \is_array($step)) {
                continue;
            }

            if (null !== $name && ($step['name'] ?? null) !== $name) {
                continue;
            }

            if (null !== $id && ($step['id'] ?? null) !== $id) {
                continue;
            }

            return $step;
        }

        self::fail('Requested workflow step was not found.');
    }

    /**
     * @param array<int, mixed> $steps
     *
     * @return array<string, mixed>
     */
    private function findVerifyDeploymentStep(array $steps): array
    {
        foreach ($steps as $step) {
            if (! \is_array($step)) {
                continue;
            }

            if (($step['uses'] ?? null) !== './.dev-tools-actions/.github/actions/github-pages/verify-deployment') {
                continue;
            }

            return $step;
        }

        self::fail('Verify deployment step was not found.');
    }
}

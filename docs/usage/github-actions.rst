GitHub Actions Workflows
========================

FastForward DevTools provides a set of reusable GitHub Actions workflows that automate testing, documentation generation, and wiki synchronization. These workflows are synchronized into consumer repositories via the ``dev-tools:sync`` command.

Workflow Layers
---------------

The automation model separates shared implementations from consumer triggers:

*   **Local composite and JavaScript actions** in ``.github/actions/`` inside
    this repository. These contain the reusable implementation details for PHP
    setup, project-board transitions, GitHub Pages handling, wiki branch
    management, and related helpers. Changelog validation, version preparation
    and publication are implemented by ``php-fast-forward/changelog`` and
    invoked through its external reusable workflow.
*   **Reusable workflows** in ``.github/workflows/`` inside this repository.
    These are the canonical automation entrypoints consumed by Fast Forward
    repositories and wrappers.
*   **Consumer wrappers** copied from ``resources/github-actions/*.yml`` into
    the consumer repository's ``.github/workflows/`` directory by
    ``dev-tools:sync``. These wrappers keep triggers and repository-specific
    defaults local while delegating implementation to the reusable workflows in
    ``php-fast-forward/dev-tools``.
*   **Workflow action source checkout** inside the reusable workflows when they
    need local action implementations from ``.github/actions/``. The reusable
    workflow checks out the upstream ``php-fast-forward/dev-tools`` source into
    a dedicated ``.dev-tools-actions`` workspace path. Jobs using shared PHP bootstrap select a verified DevTools PHAR for consumers.
    DevTools itself executes its checked-out source binary. The action-source
    checkout is not a consumer runtime dependency installation.

Wrapper Workflows
-----------------

Consumer repositories usually keep thin wrapper workflows in
``.github/workflows/`` that call the reusable workflows published by
``php-fast-forward/dev-tools``.

Example of an inherited workflow:

.. code-block:: yaml

    name: "Fast Forward Reports"
    uses: php-fast-forward/dev-tools/.github/workflows/reports.yml@v2.0.0
    secrets: inherit

Consumer wrappers select the full DevTools release tag ``@v2.0.0`` and a
compatible exact runtime version. Adopt those refs only after verifying the
published tag, workflow contents and Packagist package. Upgrades are reviewed
caller-ref and runtime-pin changes. Verify nested action-source checkout refs
too: freezing a caller alone does not freeze a moving nested checkout. The
external Changelog caller retains its independently selected ``@v0`` channel.

The packaged wrappers currently include:

*   ``tests.yml``
*   ``reports.yml``
*   ``review.yml``
*   ``changelog.yml``
*   ``wiki.yml`` for read-only pull-request generation and direct publication from ``main``
*   ``wiki-maintenance.yml`` as manual-only migration guidance for legacy wrappers
*   ``auto-assign.yml``
*   ``label-sync.yml``

The optional ``resources/github-actions-optional/test-statuses.yml`` template
is kept outside this synchronized directory. It requires an explicit copy and
repository-specific verification; ``dev-tools:sync`` does not install it.

For the protected-branch-safe preview and publish model, see
:doc:`../advanced/branch-protection-and-bot-commits`.

The standard reusable workflows support workflow-only consumers without a
local ``fast-forward/dev-tools`` Composer dependency. The shared
``setup-composer`` action selects the versioned PHAR and verifies its SHA-256
digest. Consumer dependencies remain in their own Composer installation.
The DevTools producer uses checked-out source.

The packaged callers use an exact release in ``dev-tools-version`` and read
``dev-tools-sha256`` from the consumer repository variable
``DEV_TOOLS_SHA256``. Set that variable to the trusted digest of
``dist/dev-tools`` from the selected qualified release before enabling a
caller. Keep the workflow ref, executable version and digest in agreement.
Custom callers using these reusables must supply both inputs.

For Pages configured to use GitHub Actions, the optional
``reports-native.yml`` workflow has its own adoption contract, including a
template version of at least 2.1.0. Review its current runtime requirements
separately when migrating an existing caller. Follow the `native Pages operator guide
<https://github.com/php-fast-forward/dev-tools/blob/main/resources/github-actions-optional/reports-native.md>`_
before adopting it. The legacy ``reports.yml`` workflow remains unchanged.

Dependabot Required Test Statuses
---------------------------------

The optional standalone ``test-statuses.yml`` workflow supplies commit-status
aliases for consumers whose branch protection requires unqualified names such
as ``Run Tests (8.3)``. The current first-party rollout targets twelve audited
consumer repositories with PHP 8.3, 8.4 and 8.5; this template does not infer an
arbitrary consumer's matrix or protection policy. Consumers protecting the
native qualified GitHub Actions checks do not need these aliases.

To opt in, copy
``resources/github-actions-optional/test-statuses.yml`` from a reviewed
DevTools checkout or installed package into the consumer repository as
``.github/workflows/test-statuses.yml``. Review these contracts before merging
the copied file:

* The ``workflow_run.workflows`` name and the PHP metadata check must match the
  source workflow name, currently ``Fast Forward Test Suite``.
* The source workflow path must match the API path check, currently
  ``.github/workflows/tests.yml``.
* The caller job name must match all job-name checks. The template expects
  ``tests / Run Tests (<version>)`` and control jobs prefixed with ``tests /``.
* ``EXPECTED_PHP_VERSIONS`` must list every expected version as JSON strings,
  currently ``["8.3","8.4","8.5"]``. Align those versions and the resulting
  ``Run Tests (<version>)`` contexts with branch protection.

A different caller prefix or matrix needs a reviewed adjustment to the copied
template. An additional observed test version, missing expected version,
ambiguous job or invalid attempt makes final publication fail closed; the
publisher must not silently mirror only a subset of the matrix.

After the file reaches the default branch, same-repository Dependabot ``push``
runs trigger it through ``workflow_run`` requested, in-progress and completed
events. Active attempts receive pending statuses, including reruns; terminal
attempts receive the actual per-version outcomes. A delayed start event reads
the current Run API state instead of overwriting completed results with pending.

The publisher does not check out source, install dependencies, retrieve
artifacts or caches, or run caller code. Its own job alone receives
``actions: read`` and ``statuses: write``. It verifies the source
repository, SHA, workflow ID/path/name, actor, event and attempt through
the Run API and rechecks that snapshot before writing. It validates the
configured matrix before publishing terminal results. Partial retries retain
completed results for unaffected versions and select the newest attempt for
rerun versions. A full rerun that fails or is cancelled before the matrix runs
must not reuse earlier successes: verified failed control jobs or a failed
source attempt produce failure statuses for blocked versions. Stale events and
superseded runs stop publication.

The target is the source push's verified ``head_sha``, never the
publisher's ``github.sha``, which points to the default branch.
Pull-request runs are deliberately excluded because they can test a
different merge commit; Dependabot's push run supplies this bridge.
Fork pull requests are outside this workflow's scope.

This bridge becomes active only after its file is merged into the default
branch; merely adding the template to a pull request does not activate its
lifecycle events. Verify a real Dependabot push and its required contexts after
deployment. API reads and status writes are separate operations: scheduling,
API availability and a state transition between requests prevent an atomic or
instantaneous update of every context.

Ordinary Required Test Statuses
-------------------------------

For ordinary opt-in runs, the reusable test workflow has a separate
checkout-free pending publisher after PHP version resolution. It verifies the
current run attempt and complete matrix, then marks all configured contexts
pending before the test matrix can start. Opt-out and Dependabot skips still
permit tests to run; Dependabot uses the optional lifecycle bridge described
above when its protection policy needs aliases.

If pending publication fails, the matrix is blocked and the final publisher
does not run. The final publisher requires successful pending publication and
an actual success or failure matrix outcome; skipped or cancelled matrices
cannot cause it to republish older successful jobs. Final results require a
completed job for every PHP version from the exact run and current attempt.
Missing, incomplete or ambiguous results stop publication; a result from an
earlier attempt cannot stand in for a missing job.

To refresh required contexts, use **Re-run all jobs** or dispatch a fresh run.
A partial rerun can retain its successful pending-publisher ancestor, so
previously published statuses may remain visible without verifying that attempt.
There is also a scheduling and PHP-resolution gap before the pending job runs.
A failed API read before its first POST leaves existing statuses unchanged,
and later API failures may leave only some contexts updated. Commit-status
mirroring does not provide an atomic replacement of earlier results. Prefer
native qualified checks when migrating a repository's protection policy. See
:doc:`../advanced/branch-protection-and-bot-commits` for the permission ceiling
and bot-authored commit flow.

Fast Forward Reports
--------------------

The ``reports.yml`` workflow is responsible for generating technical documentation and quality reports.

**Triggers:**
*   Push to ``main``.
*   Pull Request (opened, synchronized, reopened, closed).
*   Manual trigger (workflow_dispatch).

**Behavior:**
*   **Main Branch**: Runs all checks and deploys the final reports to the root of the ``gh-pages`` branch.
    *   Publishes ``deployment-revision.txt`` with the commit SHA, run ID and attempt, and waits up to 900 seconds for that exact marker before checking report URLs. Verification uses the publisher's retained job output, so rerunning only failed verification jobs still checks the revision that was published. A full rerun publishes and expects its new attempt. This rejects an older publication and lets a later Pages build include several previews. A missing marker, different revision or transport failure is reported as publication not yet observed. The check cannot identify a failed Pages build from the public marker alone, so its timeout points to the report writer and Pages build for inspection.
    *   After the marker matches, checks the published reports index and coverage URLs. HTTP checks default to 12 attempts at 10-second intervals, sharing a separate 180-second budget across URLs and a 10-second transfer limit (5-second connection limit). Attempts and delay accept integers from 1 to 30. A missing index after publication remains a failure. Callers that omit ``expected-revision`` retain the original health check without the publication wait. Both paths remain bounded, and a failed report writer prevents verification through the job dependency.
    *   Resolves the workflow PHP version from ``composer.lock`` or ``composer.json`` before installing dependencies.
    *   Removes ``.dev-tools/cache`` from the publish directory before deployment so repository-local tool caches never leak into GitHub Pages output.
    *   Appends a run summary with the published docs, coverage, and metrics URLs plus deployment verification status.
*   **Pull Requests**:
    *   Generates a **Preview** of the documentation, coverage, and metrics.
    *   For PRs from branches in the same repository, deploys the preview to
        ``gh-pages`` under ``previews/pr-{number}/``, verifies the published URLs,
        and adds the links to the run summary and a sticky PR comment. When the
        PR closes, the workflow removes its preview from ``gh-pages``.
    *   For PRs from forks, attaches the generated reports to the Actions run
        as a ``reports-pr-<number>`` artifact. Download it from the run summary.
    *   Groups nested command output into collapsible GitHub Actions log sections so docs, tests, and metrics are easier to inspect independently.
    *   **Concurrency**: New pushes to the same PR cancel older in-progress preview runs without affecting other PRs.
*   **Scheduled Cleanup**: A scheduled/manual cleanup removes stale ``previews/pr-{number}/`` directories for already closed pull requests.
*   **Run Summary**: Closed-preview cleanup and orphan cleanup runs append a deterministic summary of the path or counts that were removed.

Fast Forward Wiki
-----------------

The active ``wiki.yml`` wrapper calls ``wiki-direct.yml``. The workflow follows
the container repository's direct-publication model: generate first with read
permissions, then publish the generated artifact in a separate job.

* **Pull requests:** generate API Markdown and upload an artifact without Wiki
  write credentials. There are no preview-branch or parent-pointer commits.
* **Main publication:** only ``main`` publishes. The publishing job downloads
  the artifact and updates a separate checkout of the GitHub Wiki; it does not
  check out or execute the project's source code.
* **Page ownership:** ``Home.md`` is generated and replaced during publication.
  Generated ``classes/`` and ``functions/`` directories
  are replaced during publication so removed APIs do not leave stale pages.
  Maintain hand-written pages outside these generated directories and Home page.
* **Generation sources:** shared helpers and the Markdown renderer use the
  workflow's selected source revision in a separate Composer installation.
  Consumer dependencies are installed without plugins or scripts; their
  manifest, lock file, version constraints and plugin allowlist are preserved.
  The signed phpDocumentor binary and Markdown theme come from the isolated
  renderer. DevTools generates its own API using the checked-out
  ``bin/dev-tools``; consumers use the explicit pinned renderer binary.
* **Local sync:** ``dev-tools:sync`` generates Markdown in
  ``.dev-tools/wiki-generated`` and does not initialize a Git submodule.
  Explicit ``wiki --init`` remains available for legacy local workflows.

Migration from the pointer-based workflows requires updating the consumer's
``wiki.yml`` and removing its automatic maintenance triggers. The packaged
``wiki-maintenance.yml`` is now a manual-only compatibility stub. Normal sync
preserves existing files: replace the wrappers explicitly or review
``vendor/bin/dev-tools dev-tools:sync --overwrite``. Sync does not delete files missing
from its packaged source directory.

Remove only the ``.github/wiki`` gitlink and its matching ``.gitmodules``
stanza when migrating; preserve other submodules and the separate GitHub Wiki
repository. Existing Wiki content is not deleted by removing the parent
pointer. Initialize the Wiki in GitHub before enabling publication.

Legacy reusable ``wiki-preview.yml`` and ``wiki-maintenance.yml`` implementations
remain available to consumers that have not migrated. Their branch and pointer
behavior is documented in :doc:`../advanced/branch-protection-and-bot-commits`;
new wrappers use direct publication.

Fast Forward Tests
------------------

The ``tests.yml`` workflow provides standard Continuous Integration.

*   Runs PHPUnit tests across the supported PHP matrix.
*   Resolves the minimum supported PHP minor version from ``composer.lock`` or ``composer.json`` and builds the test matrix from that floor upward.
*   Runs dependency health as a separate required job.
*   Defaults the dependency-health threshold to ``--max-outdated=-1`` so
    outdated packages stay visible in CI without failing the workflow on count
    alone.
*   Surfaces logged command failures as native GitHub Actions error annotations,
    including file and line metadata when the command provides them.
*   Writes a compact run summary with the resolved PHP-version source, test
    matrix, effective coverage threshold, and dependency-health threshold.
*   Uses PR-scoped concurrency so newer pushes cancel older in-progress runs for the same pull request.

Fast Forward Changelog
----------------------

The repository and packaged consumer callers delegate to
``php-fast-forward/changelog/.github/workflows/changelog.yml@v0``.
The repository's ``changelog.yml`` is an event-driven caller, with no
``workflow_call`` interface.
This explicitly selected channel tracks published 0.x releases, including
potentially breaking minor updates. Resolve the channel and verify the exact
local Changelog release when performing release operations.
The external workflow owns fragment checks, feedback, Dependabot notes,
managed version PRs and optional publication.

The caller handles ``pull_request`` and ``pull_request_target`` lifecycle
events, pushes to ``main`` and manual dispatch. Untrusted PR checks run without
write credentials; privileged jobs read their trusted base. The external workflow runs with its own tooling on the selected Linux runner.

Both callers use the official README YAML with the owner-approved
``name: Fast Forward Changelog``, ``publish: true`` and ``version-pr-title`` overrides and one ``changelog``
job. They set ``base-branch: main``, ``source: tags``, ``comment-mode: always``,
``prepare-release: true`` and ``publish: true``. The job grants
``contents: write``, ``pull-requests: write``, ``issues: read`` and
``statuses: write``; workflow-level permissions remain empty. The external
defaults select Ubuntu, ``GITHUB_TOKEN``, ``CHANGELOG.md``, ``.changelog``,
and ``changelog/version``. The callers explicitly configure
``version-pr-title: 'chore(release): fast-forward/dev-tools v{current_version} → v{next_version}'``;
the library substitutes the validated plan's current and next versions.

Automatic PR-origin lookup uses the external default enabled policy. It
resolves missing origins from committed fragment bytes and merged PR evidence
without requiring fragment edits after opening a PR. On base pushes or manual
dispatch, the workflow prepares or refreshes a single version PR and consumes
only its accepted fragments. The single-job caller follows the external
lifecycle directly, without local post-preparation jobs.

Merging the reviewed managed version PR automatically publishes its tag and
GitHub Release from the exact approved commit. This configured operation is
already authorized and requires no second per-release approval. The workflow
never merges the version PR itself. Direct manual publication and changes to
existing Releases require separate explicit authorization.

Require the exact commit status ``Fast Forward Changelog`` on the current PR
head after a repository pilot confirms it. Managed-head validation uses the external
ownership protocol; a matching branch name alone is not a waiver. Maintainer
history exceptions must use the library's verified permission-based mechanism,
not an editable label alone. Preserve all independent repository test gates.

See the selected release's
`workflow contracts <https://github.com/php-fast-forward/changelog/blob/v0/docs/reusable-lifecycle.md>`_
and :doc:`../commands/changelog` for local previews. Inspect generated PR
ownership, notes, fragment deletions and exact-head statuses before approval.

Fast Forward Rigorous Review
----------------------------

The ``review.yml`` workflow standardizes how Fast Forward repositories request
high-signal pull-request review when a branch is no longer a draft.

**Triggers:**
*   Pull Request Target (ready_for_review).
*   Manual trigger (workflow_dispatch).

**Behavior:**
*   Resolves the target pull request from the lifecycle event or manual input.
*   Inspects the changed file list and infers high-signal review surfaces such
    as workflows, local actions, packaged skills, packaged agents, docs,
    changelog, wiki output, and source or test changes.
*   Writes a GitHub Actions step summary that points maintainers to the
    packaged ``review-guardian`` project agent and ``pull-request-review``
    skill.
*   Posts or updates a sticky pull-request comment with a deterministic review
    brief, sample changed files, and a ready-to-run prompt for the dedicated
    review agent.
*   Runs only when a pull request actually becomes ready for review, not on
    every draft update.

**Inputs:**
*   ``pull-request-number``: required only for manual dispatch.

**Repository permissions:**
*   ``contents: read``
*   ``pull-requests: write``

This workflow does not replace human review. It standardizes the review intake
moment and keeps the same review capability manually invokable for an already
open pull request.

Maintenance Workflows
---------------------

*   **Project Board Automation**:
    *   Supports both direct repository use and ``workflow_call`` wrappers in
        consumer repositories.
    *   Uses ``github.repository_owner`` to determine the owning organization
        or user.
    *   For ``php-fast-forward`` repositories, defaults to the first
        organization Project V2 when no explicit project number is provided.
    *   Consumer repositories SHOULD either pass ``project`` in the wrapper
        workflow or define ``PROJECT`` as a repository variable.
    *   The reusable workflows consistently resolve the board as
        ``inputs.project || vars.PROJECT || ''``. In practice that means:
        wrapper input wins, then the repository variable, and finally the
        php-fast-forward organization default when the reusable workflow
        supports it.
    *   Adds new issues to the project and moves them into ``Backlog``.
    *   Adds linked pull requests to the same project, mirrors milestone plus inferable project metadata, and keeps draft PRs in ``In progress`` until they are explicitly ready for review.
    *   Promotes approved pull requests into ``Ready to Merge``.
    *   Moves merged pull requests and linked issues into ``Merged``.
    *   Uses the built-in workflow token for project updates.
*   **Label Sync**: Synchronizes repository labels with ecosystem standards.

Transient Failure Retry
-----------------------

This repository also keeps a local ``retry-transient-failures.yml`` workflow
that watches completed workflow runs and decides whether a failed run looks
like a transient GitHub-side infrastructure problem rather than a logic bug in
the workflow itself.

**Behavior:**
*   Runs only after one of the repository's core workflows finishes with a
    failure.
*   Inspects failed job logs for transient GitHub-side signatures such as
    checkout or fetch HTTP 500 failures, Git transport RPC errors, and related
    internal-server-error patterns.
*   Requests a rerun only when every failed job matches those transient
    signatures. It reruns all jobs for ``Run PHPUnit Tests`` so every PHP
    version has a current-attempt result; other workflows rerun failed jobs.
*   Stops after one rerun attempt, so repeated failures still surface clearly
    to maintainers.
*   Appends a deterministic summary describing whether a rerun was requested or
    skipped.

**Non-goals:**
*   It does not retry PHPUnit failures, lint failures, changelog validation,
    or other logic or quality-signal regressions.
*   It does not introduce unbounded rerun loops.

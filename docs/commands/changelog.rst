External Fast Forward Changelog
===============================

Use the independent
`Fast Forward Changelog <https://github.com/php-fast-forward/changelog>`_
package for fragments, version planning, history and publication policy.

Runtime
-------

Choose an exact published Changelog release with a compiled ``dist/changelog``.
Review its runtime requirements and verify the executable against the trusted
release source. Put that executable on ``PATH`` or invoke it by its full path.
Run it from the consumer project. See the upstream
`PHAR distribution guide <https://github.com/php-fast-forward/changelog/blob/v0.7.1/docs/phar.md>`_
for the v0.7.1 distribution contract.

Inspect the selected runtime before running its commands:

.. code-block:: bash

   changelog list --raw
   changelog help add
   changelog help check
   changelog help version

Use ``add`` for authoring, ``check`` for contribution validation, ``status`` for
pending/version planning, ``version`` for consolidation, and ``notes`` for
release-note extraction. The external package owns these command contracts.

Contribution fragments
----------------------

Each observable change adds one independent ``.changelog/*.md`` file. For example:

.. code-block:: markdown

   ---
   category: fixed
   type: patch
   ---

   Preserves Markdown links when exporting release notes.

Or create it once through the CLI:

.. code-block:: bash

   changelog add "Preserves Markdown links when exporting release notes." --category=fixed --no-interaction
   changelog check --no-interaction

``add`` creates the fragment directory when necessary and leaves central history
unchanged. Categories describe the nature of the change; ``type`` separately
records its semantic-version impact. Preserve other contributions' fragments.
After committing the contribution, validate it against the intended Git base:

.. code-block:: bash

   changelog check --since=origin/main --no-interaction

No new ``Unreleased`` section is used. PR metadata may remain absent before a
PR exists. Automation enables ``resolve-pull-requests: true`` consistently for
planning, preparation, ownership checks and publication. It proves fragment
origins from committed bytes and merged PR evidence without rewriting fragment
metadata; no follow-up fragment edit is required after opening a PR. Unknown
origins receive no invented PR, author or commit reference. Local previews
require the explicit ``--resolve-pull-requests`` option for equivalent lookup.

History and release preparation
-------------------------------

.. code-block:: bash

   changelog status --source=tags --no-interaction
   changelog format --dry-run --no-interaction
   changelog backfill --dry-run --source=tags --no-interaction
   changelog notes <version> --no-interaction

Read ``help <command>`` before selecting write options. Test ``version`` and
other history-writing operations only in a disposable checkout: consolidation
writes ``CHANGELOG.md`` and deletes consumed fragments. Use the canonical GitHub
origin when repository discovery and comparison links depend on it. Review
introductions, published dates, descriptions, existing link bytes, footer order
and the single new version link after every rehearsal.

The repository caller selects the external workflow's ``@v0`` channel, which
tracks published 0.x releases. Resolve the workflow channel and record the
exact local CLI release used when validating release operations. Review their
compatibility.
The repository caller uses ``changelog/version`` and configures
``version-pr-title: 'chore(release): fast-forward/dev-tools v{current_version} → v{next_version}'``.
The placeholders resolve to the current and next versions from the validated
plan. The Bot owns that branch: let automation
regenerate its PR and inspect the new exact head rather than editing the branch
or forging ownership trailers.

The caller sets ``publish: true`` under the owner's explicit approval. Merging
the reviewed managed version PR automatically publishes its tag and GitHub
Release at the exact approved commit; the workflow never merges the PR itself.
Direct manual publication requires separate authorization.
The external ``notes`` command extracts the selected
version body; verify any
reference-style links also resolve when that body is rendered independently.

See :doc:`../usage/github-actions` and
:doc:`../internals/release-publishing` for automation and approval boundaries.

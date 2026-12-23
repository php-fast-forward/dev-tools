Syncing Consumer Projects
=========================

``dev-tools:sync`` explicitly manages the remaining DevTools-owned assets:
Composer scripts/metadata, funding, CODEOWNERS, workflow callers, editor
defaults, ignore/export rules, license and Git hooks. Normal sync also generates
Wiki Markdown in ``.dev-tools/wiki-generated`` without creating a submodule.

.. code-block:: bash

   vendor/bin/dev-tools dev-tools:sync --dry-run
   vendor/bin/dev-tools dev-tools:sync --check
   vendor/bin/dev-tools dev-tools:sync

Inspect generated changes. Copied workflows and existing Dependabot policy
remain preserved by default; replacement requires deliberate adoption.
Wiki generation is skipped in preview modes. ``skills`` and ``agents`` are
no longer phases. LLM Skills handles skills separately and does not synchronize
generic repository files. See :doc:`syncing-packaged-skills`.

skills
======

Synchronizes Fast Forward skills into .agents/skills directory.

Description
-----------

The ``skills`` command synchronizes packaged agent skills into the consumer
repository's ``.agents/skills`` directory using repository-relative symlinks.

Usage
-----

.. code-block:: bash

   composer skills
   vendor/bin/dev-tools skills

Options
-------

This command supports:

- ``--json`` to emit a structured machine-readable payload instead of the
  normal terminal output;
- ``--pretty-json`` to emit the same structured payload with indentation for
  terminal inspection.

Examples
--------

Synchronize skills:

.. code-block:: bash

   composer skills

Exit Codes
---------

.. list-table::
   :header-rows: 1

   * - Code
     - Meaning
   * - 0
     - Success. Skills synchronized.
   * - 1
     - Failure. No packaged skills or sync error.

Behavior
---------

- Verifies the packaged ``.agents/skills`` directory before doing any work.
- Creates the consumer ``.agents/skills`` directory when missing.
- Creates missing repository-relative symlinks to packaged skills.
- Repairs broken symlinks.
- Preserves an existing non-symlink directory instead of overwriting it.

Changelog ownership
-------------------

When the project's ``skills.json`` selects ``fast-forward-changelog`` from the
GitHub donor ``php-fast-forward/changelog`` for ``.agents/skills``, DevTools
leaves that entry to ``llm/skills``. This also applies during automatic
``dev-tools:sync`` and when the directory has not yet been created. Other
packaged skills retain their normal link behavior.

Existing links remain untouched. An older link to the DevTools bundle can
still make the manager skip that destination. Before changing ownership,
inspect the link and preserve the existing files outside skill discovery.
After an authorized migration, run ``composer skills:update --from=github``
and verify the installed files against the selected donor.

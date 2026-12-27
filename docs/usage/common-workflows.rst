Common Workflows
================

Most day-to-day work falls into one of the flows below.

.. list-table::
   :header-rows: 1

   * - Goal
     - Command
     - What happens
   * - Check everything before a pull request
     - ``vendor/bin/dev-tools standards``
     - Runs ``refactor``, ``phpdoc``, ``code-style``, and ``reports`` in
       order.
   * - Auto-fix what can be changed safely
     - ``vendor/bin/dev-tools standards --fix``
     - Passes ``--fix`` through the supported subcommands.
   * - Refresh only test results
     - ``vendor/bin/dev-tools tests``
     - Runs PHPUnit with the resolved ``phpunit.xml``.
   * - Refresh only the documentation site
     - ``vendor/bin/dev-tools docs``
     - Runs phpDocumentor using PSR-4 namespaces and the ``docs/`` guide.
   * - Record a notable pull-request change
     - ``changelog add "Describes the change." --no-interaction``
     - Creates one independent change fragment using the separate Changelog executable.
   * - Refresh procedural skills
     - ``composer skills:update --dry-run`` then ``composer skills:update``
     - LLM Skills previews and installs the configured skill sources.
   * - Trigger a rigorous review pass for a ready pull request
     - Mark the pull request ready for review or run ``review.yml`` manually
     - Posts a deterministic review brief that points maintainers to the
       ``review-guardian`` agent and ``fast-forward-pull-request-review`` skill.
   * - Inspect the next release
     - ``changelog status --source=tags --no-interaction``
     - Plans from pending fragments; the managed version PR consolidates them
       for review. Merging the reviewed managed version PR automatically
       publishes its tag and GitHub Release at the approved commit.
   * - Publish local automation defaults into a consumer repository
     - ``vendor/bin/dev-tools dev-tools:sync``
     - Updates metadata, scripts and managed repository assets explicitly.
   * - Regenerate wiki pages
     - ``vendor/bin/dev-tools wiki``
     - Builds Markdown API pages in ``.github/wiki`` by default; normal sync
       explicitly uses ``.dev-tools/wiki-generated`` without a submodule.

Choose the Right Entry Point
----------------------------

Use a PHAR pinned to an exact release for consumers. ``php bin/dev-tools`` runs the checked-out
DevTools source. Install instructions independently with LLM Skills.

A Safe Beginner Routine
-----------------------

1. Run ``vendor/bin/dev-tools tests``.
2. Run ``changelog add`` with a description when the branch
   introduces a notable change. Then run
   ``changelog check``.
3. Preview LLM Skills updates when instruction sources change.
5. Run ``vendor/bin/dev-tools docs`` if you changed guides or public APIs.
6. Run ``vendor/bin/dev-tools standards --fix`` when you want automated help.
7. Run ``vendor/bin/dev-tools standards`` before pushing.

.. tip::

   The ``standards`` command does not stop after the first failure. It attempts
   every stage and returns a failing exit code when at least one stage failed.

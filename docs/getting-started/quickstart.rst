Quickstart
==========

Follow :doc:`installation` to select an exact published runtime version.

.. code-block:: bash

   vendor/bin/dev-tools tests
   vendor/bin/dev-tools code-style
   vendor/bin/dev-tools standards

Use ``--fix`` to allow quality tools to modify files, ``--json`` for structured
results and ``--working-dir`` to select a project. Create ``docs/index.rst``
before building guides. Preview ``dev-tools:sync --dry-run`` and review the
diff before applying synchronization. Skills are installed separately through
:doc:`../usage/syncing-packaged-skills`; version 1 consumers should follow
:doc:`../usage/dev-tools-2-migration`.

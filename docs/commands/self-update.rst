self-update
===========

For Composer-managed DevTools installations, update the package through Composer
and review the resulting manifest and lockfile changes. When using an exact
version constraint, change that constraint explicitly to select a newer version.

For a standalone PHAR, choose a new exact version and use the verified setup
procedure in :doc:`../getting-started/installation`. Keep the previous verified
artifact and checksum for rollback. Explicit setup selects the executable used
on subsequent runs.

Global runtime options
----------------------

The standalone DevTools binary also accepts Composer-like global runtime
options before the command name:

.. code-block:: bash

   vendor/bin/dev-tools --working-dir=/path/to/project tests
   vendor/bin/dev-tools --workspace-dir=.artifacts reports

``--working-dir`` (or ``-d``) switches the process directory before resolving
paths, managed files, or command defaults. This lets a globally installed
binary operate on another project without first changing shell directories.
Composer executions can use Composer's own ``--working-dir``/``-d`` option.

``--workspace-dir`` (or ``-w``) changes where generated DevTools artifacts and
caches are written when command-specific paths are omitted. It does not change
the project root selected by ``--working-dir``. Composer script wrappers can use
``FAST_FORWARD_WORKSPACE_DIR=.artifacts`` to apply the same workspace policy.
Explicit command options such as ``--target``, ``--coverage``, ``--metrics``,
and ``--cache-dir`` continue to take precedence over the workspace default.

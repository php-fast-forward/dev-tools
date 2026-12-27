Installation
============

DevTools 2 ships as a pre-built Box PHAR. Use a PHP CLI that meets the
selected release's PHP and extension requirements. Install the consumer's own
dependencies before executing tests.

Composer installation
---------------------

Assign the exact published 2.x numeric version to ``DEV_TOOLS_VERSION``:

.. code-block:: bash

   composer require --dev "fast-forward/dev-tools:$DEV_TOOLS_VERSION"
   vendor/bin/dev-tools list
   vendor/bin/dev-tools tests

The binary is available at ``vendor/bin/dev-tools``. The package contains
its runtime graph inside ``dist/dev-tools`` and declares only PHP platform
requirements to Composer.

Standalone installation
-----------------------

Obtain ``dist/dev-tools`` and ``scripts/phar/install.php`` from the reviewed
release source. Set ``DEV_TOOLS_VERSION`` to the exact numeric release and
``DEV_TOOLS_SHA256`` to its independently trusted SHA-256 digest. Run setup
from the consumer root:

.. code-block:: bash

   php /path/to/install.php /path/to/dist/dev-tools "$DEV_TOOLS_SHA256" "$DEV_TOOLS_VERSION"
   .dev-tools/bin/dev-tools tests

The trusted digest identifies the exact release bytes. Setup checks the digest,
the embedded version and PHP runtime compatibility before replacing the selected
executable. Execution uses the installed copy offline.
For rollback, run the same installer with the previous verified artifact,
version and digest. Keep that artifact and provenance when upgrading.

Repository setup
----------------

Run from the consumer root or use ``--working-dir``. Repository synchronization
is explicit:

.. code-block:: bash

   vendor/bin/dev-tools dev-tools:sync --dry-run
   vendor/bin/dev-tools dev-tools:sync

Use ``.dev-tools/bin/dev-tools`` for the standalone installation.
Install skills separately through :doc:`../usage/syncing-packaged-skills`.
For DevTools development itself use ``composer install`` followed by
``php bin/dev-tools tests`` or the root ``composer dev-tools`` script.

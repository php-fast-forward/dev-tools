Standalone Runtime and Composer Scripts
=======================================

DevTools publishes a Box PHAR at ``dist/dev-tools``. Composer exposes it
as ``vendor/bin/dev-tools`` and leaves its bundled tools out of dependency
resolution. Source classes use the development autoloader.
Version 2 removes the plugin, command provider and proxy commands.
Installing or updating it does not synchronize a repository.

The binary loads its own installation's autoloader. The shared container and
``DevToolsCommandLoader`` lazily resolve Symfony Console commands. Consumer
autoloading supports tools executing project code; it does not select the CLI.

Pin an exact published version. Composer scripts may wrap the installed
binary or a verified standalone PHAR. The command
``runtime --json --no-ansi --no-interaction`` reports ``binary``, ``autoload``,
``package_root``, ``project_root`` and ``version``. In PHAR mode, the package
and autoloader paths are specific to that invocation.
See :doc:`../usage/dev-tools-2-migration`.

Architecture and Command Lifecycle
==================================

The Box PHAR extracts its private runtime for filesystem-based tools.
The source entrypoint ``bin/dev-tools`` loads the bundled autoloader and resolves ``Console\DevTools`` through the shared
container. ``DevToolsCommandLoader`` lazily discovers Symfony commands.
Commands read consumer metadata, local overrides, source and artifacts from
the working directory, while tool binaries and packaged defaults come from
the DevTools installation. ``standards`` orchestrates the default pipeline.

There is no Composer plugin or automatic install/update hook.
``dev-tools:sync`` explicitly manages repository metadata, workflow callers,
defaults and Git hooks. LLM Skills owns skill installation and provenance;
the old skill/agent link synchronizer is removed.

DevTools may require extracted config, container or other runtime libraries.
Those libraries can execute the verified PHAR without adding a reverse Composer
dependency. Tools that load consumer code still need compatible PHP APIs. Preserve actual consumer test dependencies
and validate the test/runtime boundary.

Keep process policy centralized in ``ProcessQueue`` configurators. See
:doc:`../usage/dev-tools-2-migration` for staged extraction and ownership.

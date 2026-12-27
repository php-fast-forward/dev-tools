---
category: changed
type: major
---

Ships DevTools and its bundled tools as a pre-built Box PHAR, leaving runtime
libraries out of consumer Composer dependency resolution. Supports exact-version
Composer installation or verified offline execution of a standalone copy.
Removes Composer plugin command registration, automatic install/update sync and
the skills/agents symlink commands. Exports namespaced fast-forward-* skills in
resources/skills for independent LLM Skills installation; repository metadata,
workflow defaults and Git hooks retain explicit dev-tools:sync. Documents the
version 2 migration and gradual transfer of responsibilities to released owners.

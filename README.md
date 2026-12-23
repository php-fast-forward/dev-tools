# FastForward\DevTools

Fast Forward DevTools is a standalone PHP quality and repository automation CLI.
Its self-contained Box PHAR keeps bundled tools outside the consumer's
Composer dependency graph.

[![PHP Version](https://img.shields.io/badge/php-^8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/releases/)
[![Composer Package](https://img.shields.io/badge/composer-fast--forward%2Fdev--tools-F28D1A.svg?logo=composer&logoColor=white)](https://packagist.org/packages/fast-forward/dev-tools)
[![Tests](https://img.shields.io/github/actions/workflow/status/php-fast-forward/dev-tools/tests.yml?logo=githubactions&logoColor=white&label=tests&color=22C55E)](https://github.com/php-fast-forward/dev-tools/actions/workflows/tests.yml)
[![Coverage](https://img.shields.io/badge/coverage-phpunit-4ADE80?logo=php&logoColor=white)](https://php-fast-forward.github.io/dev-tools/coverage/index.html)
[![Metrics](https://img.shields.io/badge/metrics-phpmetrics-8B5CF6?logo=php&logoColor=white)](https://php-fast-forward.github.io/dev-tools/metrics/index.html)
[![Docs](https://img.shields.io/github/deployments/php-fast-forward/dev-tools/github-pages?logo=readthedocs&logoColor=white&label=docs&labelColor=1E293B&color=38BDF8&style=flat)](https://php-fast-forward.github.io/dev-tools/index.html)
[![License](https://img.shields.io/github/license/php-fast-forward/dev-tools?color=64748B)](LICENSE)
[![GitHub Sponsors](https://img.shields.io/github/sponsors/php-fast-forward?logo=githubsponsors&logoColor=white&color=EC4899)](https://github.com/sponsors/php-fast-forward)

<p align="center">
  <img src="docs/_static/mascot-banner.png" alt="Dash coordinating tests, refactoring, and documentation at a multi-monitor DevTools workstation" width="840">
</p>

## ✨ Features

- Runs refactoring, PHPDoc, code style, tests, dependency analysis and reporting.
- Uses consumer configuration first and packaged defaults when it is absent.
- Executes with its own runtime and an explicit consumer working directory.
- Exports `fast-forward-*` skills under `resources/skills` for LLM Skills.
- Provides explicit repository synchronization for metadata, workflow callers,
  editor defaults, Git hooks, ignore rules, licensing and local Wiki Markdown.
- Delegates changelog and release policy to the independent Fast Forward Changelog.

## 🚀 Install DevTools

Choose an exact published DevTools 2.x version. Set `DEV_TOOLS_VERSION` to its
numeric version after confirming the release is available.

```bash
composer require --dev "fast-forward/dev-tools:$DEV_TOOLS_VERSION"
vendor/bin/dev-tools tests
```

The package ships a ready-built Box PHAR at `dist/dev-tools`. Composer installs
the executable and checks platform requirements. The bundled PHP tools stay
outside the consumer's Composer dependency graph.

For a project that keeps DevTools outside Composer, use the standalone PHAR
from the exact verified release. Follow the [installation guide](docs/getting-started/installation.rst)
to verify and select a project-local copy at `.dev-tools/bin/dev-tools`.

## 🛠️ Usage

```bash
# Inspect the selected CLI and runtime metadata
vendor/bin/dev-tools list
vendor/bin/dev-tools runtime --json --no-ansi --no-interaction

# Run against a different checkout and select an artifact workspace
vendor/bin/dev-tools --working-dir=/path/to/project tests
vendor/bin/dev-tools --workspace-dir=.artifacts reports

# Preview and explicitly apply repository synchronization
vendor/bin/dev-tools dev-tools:sync --dry-run
vendor/bin/dev-tools dev-tools:sync
```

Use `--json` or `--pretty-json` for structured results and `--progress` for
human-readable progress. `--pretty-json` remains valid JSON without ANSI escapes.
The runtime command reports `binary`, `autoload`, `package_root`, `project_root`
and `version`. The PHAR removes its extracted runtime at exit. Use
`--extract-runtime <new-absolute-directory>` on the verified executable when
a separate helper needs persistent runtime files.

## 🧰 Command Summary

| Command | Purpose |
|---------|---------|
| `standards` | Full quality pipeline; default command. |
| `tests` | PHPUnit with consumer-first configuration and optional coverage. |
| `code-style` | Composer Normalize and ECS; checks do not refresh the lockfile. |
| `refactor` / `phpdoc` | Rector and PHPDoc quality checks and fixes. |
| `dependencies` | Missing, unused, misplaced and outdated dependency analysis. |
| `metrics` | PhpMetrics reports. |
| `docs` / `wiki` / `reports` | HTML, Wiki Markdown and combined reports. |
| `dev-tools:sync` | Explicit metadata and repository asset synchronization. |
| `funding` / `codeowners` | Funding and ownership metadata. |
| `gitignore` / `gitattributes` / `license` / `git-hooks` | Repository defaults. |
| `runtime` | Machine-readable paths and version for the current invocation. |

Use `.dev-tools/bin/dev-tools` in place of `vendor/bin/dev-tools` for a
standalone installation. Use `php bin/dev-tools` when developing this repository.
`help <command>` exposes its current options.

Upgrade by changing the reviewed Composer pin or selecting another verified
standalone PHAR. Review workflow and skill-source pins independently.

## 🔌 Skills and Integration

[LLM Skills](https://github.com/roxblnfk/skills) installs procedural skills
independently from the executable. DevTools exports its owned skill packages
under `resources/skills/fast-forward-*`; names remain stable when responsibilities
move into dedicated repositories. See the [skill distribution guide](docs/usage/syncing-packaged-skills.rst).

Use Composer Trusted only for packages actually installed in the consumer.
Use a pinned GitHub source for external tools that are absent from its Composer
graph. Each skill has one owner. Missing trusted donor payloads are errors to
resolve, not permission to fetch a newer fallback silently.

DevTools no longer registers a Composer plugin, install/update hooks, or the
`skills` and `agents` commands. LLM Skills does not synchronize generic workflow
files, metadata or arbitrary project-agent prompts. `dev-tools:sync` remains an
explicit operation for the repository assets still owned here. Existing custom
files and Dependabot policy require review during migration.

## 🏗️ Architecture

The CLI loads its own installation's autoloader. The shared service provider
wires lazy Symfony commands, process execution, project metadata, filesystem
services and reports. Consumer source and configuration are selected through
the working directory. DevTools uses its bundled tools and loads project classes
where needed, such as while running tests. Keep dependencies for public test
APIs compatible with the selected tool runtime.

## 🛠️ Version 2 Migration

Follow the [migration and extraction strategy](docs/usage/dev-tools-2-migration.rst).
Publish and verify DevTools 2 first, then migrate each consumer in a separate PR:
pin the external runtime and skill sources, remove DevTools from `require-dev`,
replace plugin commands and local vendor paths, and verify the actual checks.
The guide also proposes issue triage without changing issue state.

## 🤝 Contributing

```bash
composer install
php bin/dev-tools tests
composer dev-tools
```

Update README and docs when commands or consumer behavior change. Add an
independent `.changelog/*.md` fragment and validate it using the selected release
of [Fast Forward Changelog](https://github.com/php-fast-forward/changelog).
Release preparation remains separate from merge and publication authority.

## 🛡 License

MIT; see [LICENSE](LICENSE).

## 🔗 Links

- [Repository](https://github.com/php-fast-forward/dev-tools)
- [Packagist](https://packagist.org/packages/fast-forward/dev-tools)
- [Documentation](docs/index.rst)
- [Workflow guide](docs/usage/github-actions.rst)

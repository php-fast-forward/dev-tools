#!/usr/bin/env bash

workspace_is_dev_tools_repository() {
    [ "${GITHUB_REPOSITORY:-}" = "php-fast-forward/dev-tools" ] && [ -f composer.json ] || return 1
    php -r '$manifest = json_decode(file_get_contents("composer.json"), true, 512, JSON_THROW_ON_ERROR); exit(($manifest["name"] ?? null) === "fast-forward/dev-tools" ? 0 : 1);'
}

resolve_dev_tools_runtime() {
    DEV_TOOLS_RUNTIME_SOURCE='phar'
    DEV_TOOLS_RUNTIME_BINARY=''
    DEV_TOOLS_RUNTIME_AUTOLOAD=''

    if workspace_is_dev_tools_repository; then
        DEV_TOOLS_RUNTIME_SOURCE='local'
        DEV_TOOLS_RUNTIME_BINARY="$(pwd)/bin/dev-tools"
        DEV_TOOLS_RUNTIME_AUTOLOAD="$(pwd)/vendor/autoload.php"
    fi
}

resolve_phar_runtime() {
    local version digest source directory
    version="${INPUT_DEV_TOOLS_VERSION:-}"
    digest="${INPUT_DEV_TOOLS_SHA256:-}"
    if [[ ! "${version}" =~ ^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; then
        echo 'dev-tools-version must be an exact published version, such as 2.0.0.' >&2
        return 1
    fi
    if [[ ! "${digest}" =~ ^[a-fA-F0-9]{64}$ ]]; then
        echo 'dev-tools-sha256 must be the trusted SHA-256 of the selected release PHAR.' >&2
        return 1
    fi

    source="${INPUT_DEV_TOOLS_SOURCE_DIRECTORY:-.dev-tools-actions}/dist/dev-tools"
    if [ ! -f "${source}" ]; then
        echo "DevTools ${version} PHAR was not found in the checked-out release: ${source}" >&2
        return 1
    fi

    directory="$(mktemp -d "${RUNNER_TEMP:-${TMPDIR:-/tmp}}/dev-tools-phar.XXXXXXXX")"
    DEV_TOOLS_RUNTIME_BINARY="${directory}/dev-tools"
    DEV_TOOLS_RUNTIME_AUTOLOAD="${directory}/runtime/vendor/autoload.php"
    install -m 755 "${source}" "${DEV_TOOLS_RUNTIME_BINARY}"
    if ! php -r 'exit(hash_equals(strtolower($argv[2]), hash_file("sha256", $argv[1])) ? 0 : 1);' "${DEV_TOOLS_RUNTIME_BINARY}" "${digest}"; then
        echo "DevTools ${version} PHAR SHA-256 does not match the trusted digest." >&2
        return 1
    fi

    php "${DEV_TOOLS_RUNTIME_BINARY}" --extract-runtime "${directory}/runtime"
}

ensure_resolved_runtime_is_available() {
    if [ ! -x "${DEV_TOOLS_RUNTIME_BINARY}" ]; then
        echo "Resolved DevTools binary is not executable: ${DEV_TOOLS_RUNTIME_BINARY}" >&2
        return 1
    fi
    if [ ! -f "${DEV_TOOLS_RUNTIME_AUTOLOAD}" ]; then
        echo "Resolved DevTools autoload file was not found: ${DEV_TOOLS_RUNTIME_AUTOLOAD}" >&2
        return 1
    fi
}

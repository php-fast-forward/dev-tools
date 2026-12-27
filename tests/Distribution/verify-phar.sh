#!/usr/bin/env bash
set -euo pipefail

source_root="$(cd "$(dirname "$0")/../.." && pwd)"
phar="$(cd "$(dirname "$1")" && pwd)/$(basename "$1")"
fixture="$(mktemp -d)"
trap 'rm -rf "$fixture"' EXIT
export COMPOSER_DISABLE_NETWORK=1
export COMPOSER_HOME="$fixture/composer-home"

mkdir -p "$fixture/package/dist" "$fixture/consumer"
cp "$phar" "$fixture/package/dist/dev-tools"
cp "$source_root/composer.json" "$fixture/package/composer.json"
cd "$fixture/consumer"
cat > composer.json <<'JSON'
{
  "repositories": [
    {"type": "path", "url": "../package", "options": {"symlink": false, "versions": {"fast-forward/dev-tools": "2.0.0"}}},
    {"packagist.org": false}
  ],
  "require-dev": {"fast-forward/dev-tools": "2.0.0"}
}
JSON
composer install --no-plugins --no-scripts --no-interaction
php -r '
    $lock = json_decode(file_get_contents("composer.lock"), true, flags: JSON_THROW_ON_ERROR);
    if ($lock["packages"] !== [] || array_column($lock["packages-dev"], "name") !== ["fast-forward/dev-tools"]) {
        throw new RuntimeException("DevTools leaked its toolchain into the consumer lock.");
    }
'
cp composer.json composer.lock "$fixture/"
php vendor/bin/dev-tools runtime --json --no-ansi --no-interaction > "$fixture/runtime.json"
php -r '
    $runtime = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
    if ($runtime["project_root"] !== getcwd() || !is_file($runtime["binary"]) || is_dir($runtime["package_root"])) {
        throw new RuntimeException("Unexpected PHAR runtime paths.");
    }
    if ($runtime["version"] !== "2.0.0") {
        throw new RuntimeException("The PHAR does not report the selected package version.");
    }
' "$fixture/runtime.json"
vendor/bin/dev-tools --version --no-ansi | grep -F '2.0.0'
vendor/bin/dev-tools hook:grumphp --version

digest="$(php -r 'echo hash_file("sha256", $argv[1]);' "$phar")"
php "$source_root/scripts/phar/install.php" "$phar" "$digest" 2.0.0
cp .dev-tools/bin/dev-tools "$fixture/previous-phar"
bad_digest="$(printf '%064d' 0)"
if php "$source_root/scripts/phar/install.php" "$phar" "$bad_digest" 2.0.0; then
    echo 'Installation accepted an incorrect digest.' >&2
    exit 1
fi
if php "$source_root/scripts/phar/install.php" "$phar" "$digest" 2.0.1; then
    echo 'Installation accepted an incorrect version.' >&2
    exit 1
fi
cmp .dev-tools/bin/dev-tools "$fixture/previous-phar"
php .dev-tools/bin/dev-tools hook:grumphp --version
php .dev-tools/bin/dev-tools --extract-runtime "$fixture/extracted"
for launcher in "$fixture/extracted/bin/dev-tools" "$fixture"/extracted/vendor/bin/*; do
    test -x "$launcher"
done
"$fixture/extracted/vendor/bin/rector" --version
"$fixture/extracted/vendor/bin/phpdoc" --version
php <<'PHP'
<?php
$manifest = json_decode(file_get_contents('../package/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$check = file_get_contents('../extracted/vendor/composer/platform_check.php');
if (!preg_match_all("/extension_loaded\\('([^']+)'\\)/", $check, $extensions)) {
    throw new RuntimeException('No bundled platform requirements found.');
}
foreach ($extensions[1] as $extension) {
    if (!isset($manifest['require']['ext-' . $extension])) {
        throw new RuntimeException('Undeclared bundled requirement: ' . $extension);
    }
}
PHP
cmp composer.json "$fixture/composer.json"
cmp composer.lock "$fixture/composer.lock"

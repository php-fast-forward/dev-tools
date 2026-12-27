<?php

declare(strict_types=1);

/**
 * Fast Forward Development Tools for PHP projects.
 *
 * This file is part of fast-forward/dev-tools project.
 *
 * @author   Felipe Sayão Lobato Abreu <github@mentordosnerds.com>
 * @license  https://opensource.org/licenses/MIT MIT License
 *
 * @see      https://github.com/php-fast-forward/
 * @see      https://github.com/php-fast-forward/dev-tools
 * @see      https://github.com/php-fast-forward/dev-tools/issues
 * @see      https://php-fast-forward.github.io/dev-tools/
 * @see      https://datatracker.ietf.org/doc/html/rfc2119
 */

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

if (2 !== $argc || file_exists($argv[1])) {
    throw new RuntimeException('Usage: php scripts/phar/prepare.php NEW_RUNTIME_DIRECTORY');
}
$root = dirname(__DIR__, 2);
$runtime = $argv[1];
$filesystem = new Filesystem();
$filesystem->mkdir($runtime, 0o700);
foreach (['src', 'resources', 'bin'] as $path) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $root . '/' . $path,
        FilesystemIterator::SKIP_DOTS
    ), RecursiveIteratorIterator::SELF_FIRST) as $file) {
        if ($file->isLink()) {
            throw new RuntimeException('Symbolic build input: ' . $file->getPathname());
        }
    }
    $filesystem->mirror($root . '/' . $path, $runtime . '/' . $path);
}
foreach ([
    'LICENSE', 'box.json', '.gitignore', 'ecs.php', 'grumphp.yml', 'phpunit.xml', 'rector.php',
    '.editorconfig', '.php-cs-fixer.dist.php', 'composer-dependency-analyser.php',
] as $path) {
    $filesystem->copy($root . '/' . $path, $runtime . '/' . $path);
}
$filesystem->copy(__DIR__ . '/stub.php', $runtime . '/stub.php');
$source = json_decode(file_get_contents($root . '/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
$lock = json_decode(file_get_contents($root . '/composer.lock'), true, flags: \JSON_THROW_ON_ERROR);
$packages = array_merge($lock['packages'], $lock['packages-dev']);
$versions = array_column($packages, 'version', 'name');
$require = $source['require'];
foreach ($source['extra']['phar']['runtime-packages'] as $name) {
    $require[$name] = $versions[$name] ?? throw new RuntimeException('Missing locked runtime root: ' . $name);
}
$manifest = [
    'name' => $source['name'],
    'license' => $source['license'],
    'version' => $source['extra']['phar']['version'],
    'require' => $require,
    'autoload' => [
        'psr-4' => [
            'FastForward\\DevTools\\' => 'src/',
        ],
    ],
    'repositories' => [[
        'type' => 'package',
        'package' => $packages,
    ], [
        'packagist.org' => false,
    ]],
    'config' => [
        'platform' => $source['config']['platform'],
        'allow-plugins' => [
            'ergebnis/composer-normalize' => true,
            '*' => false,
        ],
        'platform-check' => true,
    ],
];
$filesystem->dumpFile(
    $runtime . '/composer.json',
    json_encode($manifest, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n"
);
$process = new Process([
    'composer', 'update',
    '--no-dev', '--no-plugins', '--no-scripts', '--no-interaction', '--prefer-dist', '--no-progress', '--no-audit',
], $runtime, [
    'COMPOSER' => false,
    'COMPOSER_ROOT_VERSION' => false,
    'COMPOSER_VENDOR_DIR' => false,
], timeout: 300);
$process->mustRun(static function (string $type, string $output): void {
    fwrite(Process::ERR === $type ? \STDERR : \STDOUT, $output);
});

// The shim installs phpDocumentor via a Composer hook. Stage the pinned binary explicitly.
$phpdoc = $runtime . '/vendor/bin/phpdoc';
$download = new Process([
    'curl', '--fail', '--location', '--silent', '--show-error', '--output', $phpdoc,
    'https://github.com/phpDocumentor/phpDocumentor/releases/download/v3.10.0/phpDocumentor.phar',
], timeout: 180);
$download->mustRun();
if ('fe1e7c23ba3329aa6f19ac3c807446159a431a195ec5d9163b0c281a15105207' !== hash_file('sha256', $phpdoc)) {
    throw new RuntimeException('phpDocumentor v3.10.0 digest mismatch.');
}
chmod($phpdoc, 0o755);

#!/usr/bin/env php
<?php

declare(strict_types=1);

// Tool subprocesses and config discovery require a physical runtime tree.
Phar::mapPhar();
$extract = ($argv[1] ?? '') === '--extract-runtime';
$runtime = $extract
    ? ($argv[2] ?? '')
    : sys_get_temp_dir() . '/fast-forward-dev-tools-' . bin2hex(random_bytes(16));
if (($extract && (3 !== count($argv) || ! preg_match('~^(?:/|[A-Za-z]:[/\\\\\\\\])~', $runtime)))
    || ! mkdir($runtime, 0o700)) {
    fwrite(\STDERR, "Could not create the new DevTools runtime directory.\n");
    exit(1);
}
$keepRuntime = false;
register_shutdown_function(static function () use ($runtime, &$keepRuntime): void {
    if ($keepRuntime) {
        return;
    }

    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($runtime, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($files as $file) {
        if ($file->isDir() && ! $file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($runtime);
});
(new Phar(__FILE__))->extractTo($runtime);
require $runtime . '/vendor/composer/platform_check.php';

if ('\\' !== \DIRECTORY_SEPARATOR) {
    foreach ([$runtime . '/bin/dev-tools', ...new FilesystemIterator($runtime . '/vendor/bin')] as $launcher) {
        $launcher = (string) $launcher;
        if (! chmod($launcher, 0o755)) {
            throw new RuntimeException('Cannot mark the extracted launcher executable: ' . $launcher);
        }
    }
}

if ($extract) {
    $keepRuntime = true;
    exit(0);
}

define('FAST_FORWARD_DEV_TOOLS_PHAR', __FILE__);

if (($argv[1] ?? '') === 'hook:grumphp') {
    // Preserve inherited empty Git variables, which proc_open drops from explicit environments.
    $path = (string) getenv('PATH');
    $path = ('' === $path ? '' : $path . \PATH_SEPARATOR) . $runtime . '/vendor/bin';
    if (! putenv('PATH=' . $path)) {
        throw new RuntimeException('Could not expose the bundled GrumPHP task executables.');
    }

    $process = proc_open(
        [\PHP_BINARY, $runtime . '/vendor/bin/grumphp', ...array_slice($argv, 2)],
        [\STDIN, \STDOUT, \STDERR],
        $pipes,
    );
    exit(is_resource($process) ? proc_close($process) : 1);
}

require $runtime . '/bin/dev-tools';
__HALT_COMPILER();

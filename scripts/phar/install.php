<?php

declare(strict_types=1);

try {
    if ($argc < 4 || $argc > 5
        || !preg_match('/\A[0-9a-f]{64}\z/', $argv[2])
        || !preg_match('/\A(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\z/', $argv[3])) {
        throw new RuntimeException('Usage: php scripts/phar/install.php SOURCE_PHAR TRUSTED_SHA256 EXACT_VERSION [PROJECT_DIR]');
    }

    [, $source, $digest, $version] = $argv;
    $project = realpath($argv[4] ?? '.');
    if ($project === false || !is_dir($project) || !is_file($source) || hash_file('sha256', $source) !== $digest) {
        throw new RuntimeException('The project directory or trusted PHAR digest could not be verified.');
    }

    $directory = $project;
    foreach (['.dev-tools', 'bin'] as $segment) {
        $directory .= '/' . $segment;
        if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0700) && !is_dir($directory))) {
            throw new RuntimeException('Cannot use installation directory: ' . $directory);
        }
    }

    $lockPath = $directory . '/.install.lock';
    $lock = !is_link($lockPath) ? fopen($lockPath, 'c') : false;
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Cannot lock the DevTools installation.');
    }

    $target = $directory . '/dev-tools';
    if (is_link($target)) {
        throw new RuntimeException('The selected DevTools path is a symbolic link.');
    }

    $staged = tempnam($directory, '.dev-tools-');
    if ($staged === false) {
        throw new RuntimeException('Could not stage DevTools.');
    }
    try {
        if (!copy($source, $staged) || hash_file('sha256', $staged) !== $digest || !chmod($staged, 0755)) {
            throw new RuntimeException('The staged PHAR failed verification.');
        }
        $process = proc_open(
            [PHP_BINARY, $staged, '--version', '--no-interaction', '--no-ansi'],
            [STDIN, STDOUT, STDERR],
            $pipes,
            $project,
        );
        if (!is_resource($process) || proc_close($process) !== 0) {
            throw new RuntimeException('The staged PHAR is incompatible with this PHP runtime.');
        }
        if ((!is_file($target) || hash_file('sha256', $target) !== $digest || !is_executable($target))
            && !rename($staged, $target)) {
            throw new RuntimeException('Could not select the verified DevTools PHAR.');
        }
    } finally {
        if (is_file($staged)) {
            unlink($staged);
        }
        fclose($lock);
    }
    fwrite(STDOUT, "Selected DevTools {$version} at {$target} ({$digest}).\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}

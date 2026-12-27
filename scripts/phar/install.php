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

namespace FastForward\DevTools\Distribution;

use RuntimeException;
use Throwable;

try {
    if ($argc < 4 || $argc > 5
        || ! preg_match('/\A[0-9a-f]{64}\z/', $argv[2])
        || ! preg_match('/\A(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\z/', $argv[3])) {
        throw new RuntimeException(
            'Usage: php scripts/phar/install.php SOURCE_PHAR TRUSTED_SHA256 EXACT_VERSION [PROJECT_DIR]'
        );
    }

    [, $source, $digest, $version] = $argv;
    $project = realpath($argv[4] ?? '.');
    if (false === $project || ! is_dir($project) || ! is_file($source) || hash_file('sha256', $source) !== $digest) {
        throw new RuntimeException('The project directory or trusted PHAR digest could not be verified.');
    }

    $directory = $project;
    foreach (['.dev-tools', 'bin'] as $segment) {
        $directory .= '/' . $segment;
        if (is_link($directory) || (! is_dir($directory) && ! @mkdir($directory, 0o700) && ! is_dir($directory))) {
            throw new RuntimeException('Cannot use installation directory: ' . $directory);
        }
    }

    $lockPath = $directory . '/.install.lock';
    $lock = ! is_link($lockPath) ? fopen($lockPath, 'c') : false;
    if (false === $lock || ! flock($lock, \LOCK_EX)) {
        throw new RuntimeException('Cannot lock the DevTools installation.');
    }

    $target = $directory . '/dev-tools';
    if (is_link($target)) {
        throw new RuntimeException('The selected DevTools path is a symbolic link.');
    }

    $staged = tempnam($directory, '.dev-tools-');
    if (false === $staged) {
        throw new RuntimeException('Could not stage DevTools.');
    }
    try {
        if (! copy($source, $staged) || hash_file('sha256', $staged) !== $digest || ! chmod($staged, 0o755)) {
            throw new RuntimeException('The staged PHAR failed verification.');
        }
        $process = proc_open(
            [\PHP_BINARY, $staged, 'runtime', '--json', '--no-interaction', '--no-ansi'],
            [\STDIN, ['pipe', 'w'], \STDERR],
            $pipes,
            $project,
        );
        if (! \is_resource($process)) {
            throw new RuntimeException('Could not start the staged PHAR.');
        }
        $metadata = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (0 !== proc_close($process)) {
            throw new RuntimeException('The staged PHAR is incompatible with this PHP runtime.');
        }
        if ((json_decode($metadata, true, flags: \JSON_THROW_ON_ERROR)['version'] ?? null) !== $version) {
            throw new RuntimeException('The staged PHAR does not match the requested version.');
        }
        if ((! is_file($target) || hash_file('sha256', $target) !== $digest || ! is_executable($target))
            && ! rename($staged, $target)) {
            throw new RuntimeException('Could not select the verified DevTools PHAR.');
        }
    } finally {
        if (is_file($staged)) {
            unlink($staged);
        }
        fclose($lock);
    }
    fwrite(\STDOUT, "Selected DevTools {$version} at {$target} ({$digest}).\n");
} catch (Throwable $error) {
    fwrite(\STDERR, $error->getMessage() . \PHP_EOL);
    exit(1);
}

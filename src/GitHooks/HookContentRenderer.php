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

namespace FastForward\DevTools\GitHooks;

/**
 * Renders packaged Git hooks with project-owned configuration paths.
 */
final class HookContentRenderer
{
    /**
     * Placeholder replaced with the durable project-local GrumPHP config path.
     */
    public const string MANAGED_GRUMPHP_CONFIG_PLACEHOLDER = '__DEV_TOOLS_GRUMPHP_CONFIG__';

    /**
     * @var array<string, list<string>> exact rendered hooks from the pre-PHAR and CPX distributions
     */
    private const array LEGACY_HOOK_HASHES = [
        'pre-commit' => [
            '3c1a60c48aecb5633310f79255986f34663b1f2b7a3f915a8d11080e797cbc16',
            '920d50942d870a49bd261662dbdc64755435443ef640d55f5b0e2eb32b152d62',
        ],
        'commit-msg' => [
            '7594144d8f290cfdd6f2b4be831b703d9a9831a38002bd03796db0a32c9f89e3',
            'd6301a9e9f53e3ea08eaa1cab435698abc9850c398bbd53a237fbaf789c79d8d',
        ],
    ];

    /**
     * Checks whether DevTools manages this hook name.
     *
     * @param string $name
     */
    public function isManagedHook(string $name): bool
    {
        return isset(self::LEGACY_HOOK_HASHES[$name]);
    }

    /**
     * Matches only byte-for-byte copies of known legacy hooks.
     *
     * @param string $name
     * @param string $contents
     */
    public function ownsLegacyHook(string $name, string $contents): bool
    {
        return \in_array(hash('sha256', $contents), self::LEGACY_HOOK_HASHES[$name], true);
    }

    /**
     * Renders the hook contents for the active DevTools runtime.
     *
     * @param string $contents the packaged hook contents
     *
     * @return string the rendered hook contents
     */
    public function render(string $contents): string
    {
        return str_replace(self::MANAGED_GRUMPHP_CONFIG_PLACEHOLDER, escapeshellarg('./grumphp.yml'), $contents);
    }
}

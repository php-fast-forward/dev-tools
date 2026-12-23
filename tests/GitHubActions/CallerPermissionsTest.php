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

namespace FastForward\DevTools\Tests\GitHubActions;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

#[CoversNothing]
final class CallerPermissionsTest extends TestCase
{
    /**
     * @return void
     */
    #[Test]
    #[TestWith(['label-sync'])]
    #[TestWith(['auto-assign'])]
    public function packagedCallerWillMatchReusablePermissions(string $name): void
    {
        $caller = Yaml::parseFile(__DIR__ . '/../../resources/github-actions/' . $name . '.yml');
        $reusable = Yaml::parseFile(__DIR__ . '/../../.github/workflows/' . $name . '.yml');

        self::assertEquals($reusable['permissions'], $caller['jobs'][$name]['permissions']);
    }
}

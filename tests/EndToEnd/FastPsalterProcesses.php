<?php

declare(strict_types=1);

namespace Psalm\Tests\EndToEnd;

use Override;
use Symfony\Component\Process\Process;

use function array_slice;
use function basename;
use function in_array;
use function str_starts_with;

/**
 * Runs `psalter`, `psalm-refactor` and `psalm --alter|--refactor` on a project of a few files with `--threads=1`:
 * with more threads, they load all the classes of the worker pool, which forks for no file here. They also don't
 * restart PHP to apply the opcache settings, which a short run does not repay.
 *
 * Test cases that call asAUserWould() run these commands as they are.
 *
 * @psalm-require-extends PsalmEndToEndTestCase
 */
trait FastPsalterProcesses
{
    private static bool $asAUser = false;

    #[Override]
    public function setUp(): void
    {
        self::$asAUser = false;
        parent::setUp();
    }

    protected static function asAUserWould(): void
    {
        self::$asAUser = true;
    }

    /**
     * @param list<string> $command
     * @param array<string, string|false>|null $env
     */
    #[Override]
    protected static function newProcess(
        array $command,
        ?string $cwd = null,
        ?array $env = null,
        ?string $input = null,
    ): Process {
        if (!self::$asAUser && isset($command[1]) && self::altersCode($command)) {
            $command = [...array_slice($command, 0, 2), '--threads=1', ...array_slice($command, 2)];
            $env = ($env ?? []) + ['PSALTER_ALLOW_XDEBUG' => '1', 'PSALM_ALLOW_XDEBUG' => '1'];
        }

        return parent::newProcess($command, $cwd, $env, $input);
    }

    /**
     * @param list<string> $command PHP_BINARY, the script, then its arguments
     */
    private static function altersCode(array $command): bool
    {
        $script = basename($command[1]);
        $args = array_slice($command, 2);

        foreach ($args as $arg) {
            if (str_starts_with($arg, '--threads')) {
                return false;
            }
        }

        return $script === 'psalter'
            || $script === 'psalm-refactor'
            || ($script === 'psalm' && (in_array('--alter', $args, true) || in_array('--refactor', $args, true)));
    }
}

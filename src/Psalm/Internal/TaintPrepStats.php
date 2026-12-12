<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function file_put_contents;
use function getenv;
use function hrtime;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;

use const FILE_APPEND;

/**
 * Diagnostic only: with PSALM_TAINT_PREP_STATS=<file>, appends one JSON line per record.
 *
 * @internal
 */
final class TaintPrepStats
{
    private static ?int $t = null;

    public static function enabled(): bool
    {
        return (string) getenv('PSALM_TAINT_PREP_STATS') !== '';
    }

    /** @param array<string, mixed> $data */
    public static function record(string $name, array $data = []): void
    {
        $file = (string) getenv('PSALM_TAINT_PREP_STATS');
        if ($file === '') {
            return;
        }
        $now = hrtime(true);
        $data = ['name' => $name, 'ms_since_last' => self::$t === null ? 0 : (int) (($now - self::$t) / 1_000_000)]
            + $data
            + ['usage' => memory_get_usage() >> 20, 'peak' => memory_get_peak_usage() >> 20];
        file_put_contents($file, json_encode($data) . "\n", FILE_APPEND);
        self::$t = hrtime(true);
    }
}

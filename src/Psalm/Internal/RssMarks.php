<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function file_get_contents;
use function file_put_contents;
use function getenv;
use function getmypid;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function preg_match;
use function register_shutdown_function;

use const FILE_APPEND;

/**
 * Diagnostic only: with PSALM_RSS_MARKS=<file>, appends one JSON line per mark with PHP's counters and the
 * process's VmRSS / VmHWM (MB).
 *
 * @internal
 */
final class RssMarks
{
    private static bool $registered = false;

    public static function mark(string $name, int $extra = -1): void
    {
        $file = (string) getenv('PSALM_RSS_MARKS');
        if ($file === '') {
            return;
        }
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function(static fn() => self::mark('shutdown'));
        }
        $status = (string) @file_get_contents('/proc/self/status');
        $rss = preg_match('/^VmRSS:\s+(\d+)/m', $status, $m) ? (int) $m[1] >> 10 : -1;
        $hwm = preg_match('/^VmHWM:\s+(\d+)/m', $status, $m) ? (int) $m[1] >> 10 : -1;
        file_put_contents($file, json_encode([
            'mark' => $name,
            'pid' => getmypid(),
            'extra' => $extra,
            't' => microtime(true),
            'usage' => memory_get_usage() >> 20,
            'usage_real' => memory_get_usage(true) >> 20,
            'peak' => memory_get_peak_usage() >> 20,
            'peak_real' => memory_get_peak_usage(true) >> 20,
            'rss' => $rss,
            'hwm' => $hwm,
        ]) . "\n", FILE_APPEND);
    }
}

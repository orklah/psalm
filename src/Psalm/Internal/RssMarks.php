<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function array_pop;
use function file_get_contents;
use function file_put_contents;
use function gc_status;
use function getenv;
use function getmypid;
use function in_array;
use function is_array;
use function is_object;
use function json_encode;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function preg_match;
use function preg_match_all;
use function register_shutdown_function;
use function spl_object_id;

use const FILE_APPEND;

/**
 * Diagnostic only: with PSALM_RSS_MARKS=<file>, appends one JSON line per mark with PHP's counters, the
 * process's VmRSS / VmHWM (MB), and the smaps_rollup page classes (MB).
 *
 * @internal
 */
final class RssMarks
{
    private static bool $registered = false;

    /** @var array<string, int> */
    private static array $counts = [];

    /** @var list<mixed> */
    public static array $kept = [];

    private const POINTS = [1, 2, 5, 10, 25, 50, 100, 200, 400, 800, 1600, 3200, 6400];

    public static function enabled(string $experiment): bool
    {
        return (string) getenv('PSALM_COW_' . $experiment) === '1';
    }

    /** Marks the 1st, 2nd, 5th... call with the same name. */
    public static function count(string $name): void
    {
        $n = (self::$counts[$name] ?? 0) + 1;
        self::$counts[$name] = $n;
        if (in_array($n, self::POINTS, true)) {
            self::mark($name . '_' . $n, $n);
        }
    }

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
        $smaps = [];
        $rollup = (string) @file_get_contents('/proc/self/smaps_rollup');
        if (preg_match_all('/^(\w+):\s+(\d+) kB/m', $rollup, $all)) {
            foreach ($all[1] as $i => $key) {
                $smaps[$key] = (int) $all[2][$i] >> 10;
            }
        }
        $gc = gc_status();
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
            'pss' => $smaps['Pss'] ?? -1,
            'pss_anon' => $smaps['Pss_Anon'] ?? -1,
            'sh_clean' => $smaps['Shared_Clean'] ?? -1,
            'sh_dirty' => $smaps['Shared_Dirty'] ?? -1,
            'pr_clean' => $smaps['Private_Clean'] ?? -1,
            'pr_dirty' => $smaps['Private_Dirty'] ?? -1,
            'anon' => $smaps['Anonymous'] ?? -1,
            'anon_huge' => $smaps['AnonHugePages'] ?? -1,
            'gc_roots' => $gc['roots'],
            'gc_buf' => $gc['buffer_size'] ?? -1,
            'gc_runs' => $gc['runs'],
        ]) . "\n", FILE_APPEND);
    }

    /**
     * Reads every value reachable from $value once, as the analysis reads storages: each read of a refcounted value
     * writes its refcount.
     */
    public static function touch(mixed $value): int
    {
        $seen = [];
        $stack = [$value];
        $n = 0;
        while ($stack) {
            $v = array_pop($stack);
            $n++;
            if (is_object($v)) {
                $id = spl_object_id($v);
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                foreach ((array) $v as $p) {
                    if (is_array($p) || is_object($p)) {
                        $stack[] = $p;
                    }
                }
            } elseif (is_array($v)) {
                foreach ($v as $p) {
                    if (is_array($p) || is_object($p)) {
                        $stack[] = $p;
                    }
                }
            }
        }

        return $n;
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Internal;

use function file_get_contents;
use function file_put_contents;
use function getenv;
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

    /**
     * Diagnostic only: with PSALM_GC_POINTS=<comma-separated points>, at the given point, collects the cycles (a point
     * ending in _cycles) and hands back the empty pages.
     */
    public static function gcPoint(string $point): void
    {
        self::mark('point:' . $point);
        $points = explode(',', (string) getenv('PSALM_GC_POINTS'));
        if (\in_array($point . '_cycles', $points, true)) {
            $collected = \gc_collect_cycles();
            self::mark('collected:' . $point . ':' . $collected);
            \gc_mem_caches();
            self::mark('gc:' . $point);
        } elseif (\in_array($point, $points, true)) {
            \gc_mem_caches();
            self::mark('gc:' . $point);
        }
    }

    private static int $files = 0;

    private static float $gc_seconds = 0.0;

    /**
     * Diagnostic only: before each file the analysis runs in this process; with PSALM_GC_EVERY=<n>, hands back the
     * empty pages every n files. Marks every 250 files.
     */
    private static int $gc_calls = 0;

    private static int $last_real = 0;

    private static int $last_used = 0;

    private static int $last_slack = 0;

    /**
     * Diagnostic only: before each file the analysis runs in this process, hands back the empty pages with
     * PSALM_GC_EVERY=<n> every n files, with PSALM_GC_GROW=<MB> when memory_get_usage(true) grew by that much since
     * the last call while memory_get_usage() did not, with PSALM_GC_SLACK=<MB> when memory_get_usage(true) -
     * memory_get_usage() grew by that much since the last call. Marks every 250 files.
     */
    public static function beforeFile(): void
    {
        self::$files++;
        $real = memory_get_usage(true);
        $used = memory_get_usage();
        if (self::$files === 1) {
            self::$last_real = $real;
            self::$last_used = $used;
            self::$last_slack = $real - $used;
        }
        $every = (int) getenv('PSALM_GC_EVERY');
        $grow = (int) getenv('PSALM_GC_GROW');
        $slack = (int) getenv('PSALM_GC_SLACK');
        if (($every > 0 && self::$files % $every === 0)
            || ($grow > 0 && $real - self::$last_real >= $grow << 20 && $used <= self::$last_used)
            || ($slack > 0 && ($real - $used) - self::$last_slack >= $slack << 20)
        ) {
            $start = microtime(true);
            \gc_mem_caches();
            self::$gc_seconds += microtime(true) - $start;
            self::$gc_calls++;
            self::$last_real = memory_get_usage(true);
            self::$last_used = memory_get_usage();
            self::$last_slack = self::$last_real - self::$last_used;
        } elseif ($grow > 0 && $used > self::$last_used) {
            // a heap that grows because the run needs more is not a heap to hand back
            self::$last_real = $real;
            self::$last_used = $used;
        }
        if (self::$files % 250 === 0) {
            self::mark('file_' . self::$files . ':gc_s=' . \round(self::$gc_seconds, 3) . ':gc_calls=' . self::$gc_calls);
        }
    }

    /**
     * Diagnostic only: the analysis' gc calls so far.
     */
    public static function gcSummary(): void
    {
        self::mark('gc_summary:files=' . self::$files . ':gc_s=' . \round(self::$gc_seconds, 3) . ':gc_calls=' . self::$gc_calls);
    }

    public static function mark(string $name): void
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

<?php

declare(strict_types=1);

namespace Psalm\Internal\Codebase;

use Closure;
use ReflectionObject;

use function arsort;
use function count;
use function fwrite;
use function gc_collect_cycles;
use function get_class;
use function getenv;
use function is_array;
use function memory_get_peak_usage;
use function memory_get_usage;
use function microtime;
use function round;
use function sprintf;

use const STDERR;

/**
 * @internal temporary instrumentation
 * @psalm-suppress all
 */
final class TaintMemDebug
{
    public static function enabled(): bool
    {
        return getenv('PSALM_TAINT_MEM') === '1';
    }

    private static function mb(int $b): string
    {
        return (string) round($b / 1048576, 1) . 'MB';
    }

    public static function line(string $label): void
    {
        if (!self::enabled()) {
            return;
        }
        fwrite(STDERR, sprintf(
            "[taintmem] %.1fs %s usage=%s peak=%s\n",
            microtime(true) - (float) $_SERVER['REQUEST_TIME_FLOAT'],
            $label,
            self::mb(memory_get_usage()),
            self::mb(memory_get_peak_usage()),
        ));
    }

    public static function counts(string $label, object $o, int $min = 1000): void
    {
        if (!self::enabled()) {
            return;
        }
        self::line($label);
        $counts = [];
        foreach ((new ReflectionObject($o))->getProperties() as $p) {
            if ($p->isStatic() || !$p->isInitialized($o)) {
                continue;
            }
            $v = $p->getValue($o);
            if (is_array($v)) {
                $n = count($v);
                $sub = 0;
                foreach ($v as $x) {
                    if (is_array($x)) {
                        $sub += count($x);
                    }
                }
                if ($n + $sub >= $min) {
                    $counts[$p->getName() . " (n=$n, inner=$sub)"] = $n + $sub;
                }
            }
        }
        arsort($counts);
        foreach ($counts as $k => $_) {
            fwrite(STDERR, "[taintmem]   " . get_class($o) . "::$k\n");
        }
    }

    /**
     * Measures the memory each non-readonly array property holds by emptying it. Destroys the object's state.
     */
    public static function drop(string $label, object $o): void
    {
        if (!self::enabled()) {
            return;
        }
        gc_collect_cycles();
        self::line("drop $label start");
        $sizes = [];
        foreach ((new ReflectionObject($o))->getProperties() as $p) {
            if ($p->isStatic() || !$p->isInitialized($o) || $p->isReadOnly()) {
                continue;
            }
            $v = $p->getValue($o);
            if (!is_array($v) || !$v) {
                continue;
            }
            unset($v);
            $before = memory_get_usage();
            $name = $p->getName();
            Closure::bind(static function (object $o) use ($name): void {
                $o->$name = [];
            }, null, get_class($o))($o);
            $sizes[$name] = $before - memory_get_usage();
        }
        arsort($sizes);
        foreach ($sizes as $k => $s) {
            if ($s > 5 * 1048576) {
                fwrite(STDERR, "[taintmem]   drop " . get_class($o) . "::$k " . self::mb($s) . "\n");
            }
        }
        self::line("drop $label end");
    }
}

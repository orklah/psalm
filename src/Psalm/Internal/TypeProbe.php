<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Storage\FunctionLikeParameter;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\Union;
use WeakMap;

/** Counts what a table of unique types would save. Prints on STDERR at the end. */
final class TypeProbe
{
    /** @var array<string, int> content => number */
    private static array $table = [];
    private static int $next = 1;
    private static ?WeakMap $atomics = null;
    /** @var array<int, object> */
    private static array $held = [];

    /** the time spent in the probe itself */
    public static int $overhead = 0;
    /** of it, to number types never numbered (what a table would cost), and types already numbered */
    private static int $fresh_ns = 0;
    private static int $fresh_unions = 0;
    private static int $fresh_atomics = 0;
    private static int $distinct_unions = 0;
    private static int $distinct_atomics = 0;

    private static int $in_hit = 0;
    private static int $avoidable = 0;
    private static int $avoidable_hits = 0;
    private static int $lookups_outside_hits = 0;

    /** @var array<string, array<string, true>> */
    private static array $seen = [];
    /** @var array<string, int> */
    private static array $depth = [];
    /** @var array<string, array{calls: int, hits: int, hit_ns: int, miss_ns: int, outer_hits: int, cheap: int}> */
    private static array $ops = [];

    public static int $clones = 0;
    public static int $clones_ns = 0;
    public static int $clones_only_nodes_fresh = 0;
    private static bool $started = false;

    private const SKIPPED = ['checked' => true, 'offset_start' => true, 'offset_end' => true, 'text' => true,
        'projections' => true, 'location' => true, 'type_location' => true, 'signature_type_location' => true, ];

    /** @var array<class-string, array<string, true>> the keys of (array) $object that are left out */
    private static array $skipped = [];

    private static function start(): void
    {
        self::$started = true;
        self::$atomics = new WeakMap();
        register_shutdown_function(self::report(...));
    }

    private static function number(string $content, bool $union): int
    {
        $key = hash('xxh128', $content, true);
        $number = self::$table[$key] ?? null;
        if ($number === null) {
            $number = self::$table[$key] = self::$next++;
            if ($union) {
                self::$distinct_unions++;
            } else {
                self::$distinct_atomics++;
            }
        }
        return $number;
    }

    public static function union(Union $union): int
    {
        if ($union->probe_id !== null) {
            return $union->probe_id;
        }
        $parts = $union->getRecursiveParts();
        $content = ($parts === null ? 'u' : 'r') . ($union->flags & ~Union::CHECKED) . '|' . $union->int_mask_bits . '|'
            . $union->initialized_class;
        foreach ($parts ?? $union->getAtomicTypes() as $atomic) {
            $content .= '|' . self::atomic($atomic);
        }
        self::$fresh_unions++;
        return $union->probe_id = self::number($content, true);
    }

    public static function atomic(Atomic $atomic): int
    {
        $number = self::$atomics[$atomic] ?? null;
        if ($number !== null) {
            return $number;
        }
        self::$fresh_atomics++;
        $number = self::number($atomic::class . self::object($atomic), false);
        self::$atomics[$atomic] = $number;
        return $number;
    }

    private static function object(object $object): string
    {
        $properties = (array) $object;
        $skipped = self::$skipped[$object::class] ?? null;
        if ($skipped === null) {
            $skipped = [];
            foreach ($properties as $key => $_) {
                $name = ($p = strrpos((string) $key, "\0")) === false ? $key : substr((string) $key, $p + 1);
                if (isset(self::SKIPPED[$name])) {
                    $skipped[$key] = true;
                }
            }
            self::$skipped[$object::class] = $skipped;
        }
        $content = '';
        foreach ($properties as $key => $value) {
            if (!isset($skipped[$key])) {
                $content .= ';' . (is_string($value) ? strlen($value) . $value : self::value($value));
            }
        }
        return $content;
    }

    public static function value(mixed $value): string
    {
        if ($value === null) {
            return 'n';
        }
        if (is_string($value)) {
            return 's' . strlen($value) . $value;
        }
        if (is_bool($value)) {
            return $value ? 't' : 'f';
        }
        if (is_int($value)) {
            return 'i' . $value;
        }
        if (is_float($value)) {
            return 'd' . pack('d', $value);
        }
        if ($value instanceof Union) {
            return 'U' . self::union($value);
        }
        if ($value instanceof Atomic) {
            return 'A' . self::atomic($value);
        }
        if (is_array($value)) {
            $content = '[';
            foreach ($value as $key => $item) {
                $content .= $key . '=' . self::value($item) . ',';
            }
            return $content . ']';
        }
        if ($value instanceof FunctionLikeParameter || $value instanceof \Psalm\Storage\Assertion) {
            return 'P' . $value::class . self::object($value);
        }
        if (is_object($value)) {
            $id = spl_object_id($value);
            self::$held[$id] = $value;
            return 'O' . $id;
        }
        return '?';
    }

    /**
     * @param list<mixed> $args
     * @return array{string, bool, int, int}
     */
    public static function enter(string $op, array $args): array
    {
        $start = hrtime(true);
        if (!self::$started) {
            self::start();
        }
        $fresh = self::$fresh_unions + self::$fresh_atomics;
        $key = '';
        foreach ($args as $arg) {
            $key .= $arg instanceof Union ? ($arg->probe_id ?? self::union($arg)) . ',' : self::value($arg) . ',';
        }
        $now = hrtime(true);
        if (self::$fresh_unions + self::$fresh_atomics !== $fresh) {
            self::$fresh_ns += $now - $start;
        }
        if (strlen($key) > 40) {
            $key = hash('xxh128', $key, true);
        }
        $hit = isset(self::$seen[$op][$key]);
        if (!$hit) {
            self::$seen[$op][$key] = true;
        }
        self::$ops[$op] ??= ['calls' => 0, 'hits' => 0, 'hit_ns' => 0, 'miss_ns' => 0, 'outer_hits' => 0, 'cheap' => 0];
        self::$ops[$op]['calls']++;
        self::$depth[$op] = (self::$depth[$op] ?? 0) + 1;
        if (self::$in_hit === 0) {
            self::$lookups_outside_hits++;
        }
        if ($hit) {
            self::$ops[$op]['hits']++;
            self::$in_hit++;
        }
        $end = hrtime(true);
        self::$overhead += $end - $start;
        return [$op, $hit, $end, self::$overhead];
    }

    /** @param array{string, bool, int, int} $frame */
    public static function leave(array $frame): void
    {
        $now = hrtime(true);
        [$op, $hit, $start, $overhead] = $frame;
        $ns = $now - $start - (self::$overhead - $overhead);
        $outer = --self::$depth[$op] === 0;
        if ($outer) {
            self::$ops[$op][$hit ? 'hit_ns' : 'miss_ns'] += $ns;
        }
        if ($hit) {
            if ($outer) {
                self::$ops[$op]['outer_hits']++;
            }
            if (--self::$in_hit === 0) {
                self::$avoidable += $ns;
                self::$avoidable_hits++;
                if ($ns < 500) {
                    self::$ops[$op]['cheap']++;
                }
            }
        }
        self::$overhead += hrtime(true) - $now;
    }

    public static function report(): void
    {
        // the cost of reading the clock, that each timed call includes
        $t = hrtime(true);
        for ($i = 0; $i < 100_000; $i++) {
            hrtime(true);
        }
        $clock = (hrtime(true) - $t) / 100_000;
        $total = (int) ((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1e9);
        foreach (self::$ops as $op => $counts) {
            self::$ops[$op]['distinct'] = count(self::$seen[$op]);
        }
        fwrite(STDERR, "\nTYPEPROBE " . json_encode([
            'total_ms' => (int) ($total / 1e6),
            'overhead_ms' => (int) (self::$overhead / 1e6),
            'net_ms' => (int) (($total - self::$overhead) / 1e6),
            'clock_ns' => round($clock, 1),
            'avoidable_ms' => (int) (self::$avoidable / 1e6),
            'avoidable_hits' => self::$avoidable_hits,
            'lookups_outside_hits' => self::$lookups_outside_hits,
            'fresh_ms' => (int) (self::$fresh_ns / 1e6),
            'fresh_unions' => self::$fresh_unions,
            'fresh_atomics' => self::$fresh_atomics,
            'distinct_unions' => self::$distinct_unions,
            'distinct_atomics' => self::$distinct_atomics,
            'node_copies' => self::$clones,
            'node_copies_ms' => (int) (self::$clones_ns / 1e6),
            'peak_mb' => (int) (memory_get_peak_usage() / 1e6),
            'ops' => array_map(static fn(array $c): array => array_map(
                static fn(string $k, int $v): string => $k . '=' . (str_ends_with($k, '_ns') ? (int) ($v / 1e6) . 'ms' : $v),
                array_keys($c),
                $c,
            ), self::$ops),
        ], JSON_PRETTY_PRINT) . "\n");
    }
}

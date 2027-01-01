<?php

declare(strict_types=1);

namespace Psalm\Internal;

/** Time of the type operations, and what keys of several sorts would have avoided */
final class TypeProbe
{
    private const KEPT = 50000;
    private static int $overhead = 0;
    private static int $start = 0;
    /** @var array<string, int> */
    private static array $depth = [];
    private static array $hit_depth = [];
    private static array $seen = [];
    private static array $ring = [];
    private static array $last = [];
    public static array $t = [];

    /** @param array<string, callable():string> $keys */
    public static function run(string $op, array $keys, array $refs, callable $f): mixed
    {
        $o0 = hrtime(true);
        if (self::$start === 0) {
            self::$start = $o0;
            register_shutdown_function(self::dump(...));
        }
        $hits = [];
        $t = &self::$t[$op];
        $t ??= ['calls' => 0, 'outer' => 0, 'ns' => 0, 'hist' => [], 'keys' => []];
        $t['calls']++;
        foreach ($keys as $name => $make) {
            $a = hrtime(true);
            $k = $make();
            $b = hrtime(true);
            $s = &$t['keys'][$name];
            $s ??= ['key_ns' => 0, 'hits' => 0, 'saved_ns' => 0, 'hit_ns' => 0];
            $s['key_ns'] += $b - $a;
            if (str_starts_with($name, 'last')) {
                $hit = (self::$last[$op][$name][strstr($k, '#', true)] ?? null) === $k;
                self::$last[$op][$name][strstr($k, '#', true)] = $k;
            } else {
                $hit = isset(self::$seen[$op][$name][$k]);
                self::$seen[$op][$name][$k] = true;
                self::$ring[$op][$name][] = $k;
                if (count(self::$ring[$op][$name]) >= 2 * self::KEPT) {
                    self::$ring[$op][$name] = array_slice(self::$ring[$op][$name], self::KEPT);
                    self::$seen[$op][$name] = array_fill_keys(self::$ring[$op][$name], true);
                }
            }
            if ($hit) {
                $s['hits']++;
                $hits[$name] = (self::$hit_depth[$op][$name] ?? 0) === 0;
                self::$hit_depth[$op][$name] = (self::$hit_depth[$op][$name] ?? 0) + 1;
            }
            unset($s);
        }
        // no id of an object of a key still in the ring is given again
        self::$ring[$op]['refs'][] = $refs;
        if (count(self::$ring[$op]['refs']) >= 2 * self::KEPT) {
            self::$ring[$op]['refs'] = array_slice(self::$ring[$op]['refs'], self::KEPT);
        }
        $outer = (self::$depth[$op] ?? 0) === 0;
        self::$depth[$op] = (self::$depth[$op] ?? 0) + 1;
        unset($t);
        $start = hrtime(true);
        self::$overhead += $start - $o0;
        $before = self::$overhead;
        try {
            return $f();
        } finally {
            $end = hrtime(true);
            $ns = $end - $start - (self::$overhead - $before);
            self::$depth[$op]--;
            if ($outer) {
                self::$t[$op]['outer']++;
                self::$t[$op]['ns'] += $ns;
                $h = (int) floor(log10(max(1, $ns)));
                self::$t[$op]['hist'][$h] ??= [0, 0];
                self::$t[$op]['hist'][$h][0]++;
                self::$t[$op]['hist'][$h][1] += $ns;
            }
            foreach ($hits as $name => $counted) {
                self::$hit_depth[$op][$name]--;
                if ($counted) {
                    self::$t[$op]['keys'][$name]['saved_ns'] += $ns;
                }
            }
            self::$overhead += hrtime(true) - $end;
        }
    }

    private static int $unique = 0;
    public static array $null = [0, 0, 0];

    /** @param array<mixed> $types */
    public static function key(array $types, string|int $options, bool $nodes): string
    {
        $key = (string) $options;
        foreach ($types as $type) {
            if (!is_object($type)) { $key .= '/'; continue; }
            $part = $type instanceof \Psalm\Type\Union ? TypeKey::ofUnion($type, false) : TypeKey::ofAtomic($type);
            if ($part === null) { self::$null[0]++; return '-' . self::$unique++; }
            if (!$nodes && $part[0] === '~') { self::$null[1]++; return '-' . self::$unique++; }
            $key .= '/' . $part;
        }
        self::$null[2]++;
        return strlen($key) > 64 ? hash('xxh128', $key, true) : $key;
    }

    public static function bounds(\Psalm\Internal\Type\TemplateResult $result): array
    {
        $r = [];
        foreach ($result->lower_bounds as $name => $m) { foreach ($m as $class => $b) { foreach ($b as $x) { $r[] = $x->type; } } }
        return $r;
    }

    public static function site(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 9) as $f) {
            $file = $f['file'] ?? '';
            if (!str_ends_with($file, 'TypeProbe.php') && !str_ends_with($file, 'Type.php') && !str_ends_with($file, 'TypeCombiner.php')
                && !str_ends_with($file, 'TypeExpander.php') && !str_ends_with($file, 'UnionTypeComparator.php')) {
                return basename($file) . ':' . ($f['line'] ?? 0);
            }
        }
        return '?';
    }

    /** @param array<\Psalm\Type\Atomic> $types */
    public static function ids(array $types): string
    {
        $k = '';
        foreach ($types as $type) {
            $k .= spl_object_id($type) . ',';
        }
        return $k;
    }

    /** @param array<\Psalm\Type\Atomic> $types */
    public static function texts(array $types): string
    {
        $k = '';
        foreach ($types as $type) {
            $k .= $type->getId() . ($type->from_docblock ? '!' : '') . '|';
        }
        return $k;
    }

    public static function dump(): void
    {
        $out = ['total_ns' => hrtime(true) - self::$start - self::$overhead, 'overhead_ns' => self::$overhead, 'null' => self::$null, 'refused' => TypeKey::$refused, 'ops' => self::$t];
        file_put_contents((getenv('EXCIMER_OUT') ?: 'probe') . '.types.json', json_encode($out, JSON_PRETTY_PRINT));
    }
}

<?php
// Counts, for the functions memo-apply.php wraps, the calls that get the very same objects again (identity key) or
// types with the same ids again (structural key), whether the result is then the same, and the time of these calls.
// Each label keeps at most MEMO_WINDOW keys and starts over past it, as a bounded cache would.
// Times leave out the probe's own work. A repeat inside a call that is itself a repeat isn't counted as saved.

final class PsalmMemo
{
    public static array $c = [];
    private static array $seen = ['id' => [], 'struct' => []];
    /** open calls: [label, identity key, structural key, args, identity hit, structural hit, start, overhead at start] */
    private static array $stack = [];
    private static int $in_id = 0;
    private static int $in_struct = 0;
    private static array $depth = [];
    private static int $overhead = 0;
    public static int $window = 50000;

    private static function key(mixed $v, bool $struct): string
    {
        if (is_object($v)) {
            if ($struct && $v instanceof \Psalm\Type\Union) {
                return $v->getId() . ($v->from_docblock ? 'd' : '') . ($v->possibly_undefined ? 'u' : '');
            }
            if ($struct && $v instanceof \Psalm\Type\Atomic) {
                return $v->getId() . ($v->from_docblock ? 'd' : '');
            }
            if ($struct && $v instanceof \Psalm\Internal\Clause) {
                return (string) $v->hash;
            }
            return '#' . spl_object_id($v);
        }
        if (is_array($v)) {
            $k = '[';
            foreach ($v as $i => $e) {
                $k .= $i . '=' . self::key($e, $struct) . ',';
            }
            return $k . ']';
        }
        return $v === null ? '~' : (is_bool($v) ? ($v ? 'T' : 'F') : (string) $v);
    }

    public static function start(string $label, array $args): array
    {
        $in = hrtime(true);
        $id = self::key($args, false);
        $struct = self::key($args, true);
        $c = &self::$c[$label];
        $c ??= array_fill_keys(['calls', 'outer_ns', 'id_hits', 'id_same', 'id_ns', 'struct_hits', 'struct_same',
            'struct_ns', 'resets'], 0);
        $c['calls']++;
        $id_hit = isset(self::$seen['id'][$label][$id]);
        $struct_hit = isset(self::$seen['struct'][$label][$struct]);
        $frame = [$label, $id, $struct, $args, $id_hit, $struct_hit, self::$in_id, self::$in_struct,
            self::$depth[$label] ?? 0, 0, 0];
        self::$depth[$label] = $frame[8] + 1;
        if ($id_hit) {
            self::$in_id++;
        }
        if ($struct_hit) {
            self::$in_struct++;
        }
        $now = hrtime(true);
        self::$overhead += $now - $in;
        $frame[9] = self::$overhead;
        $frame[10] = hrtime(true);
        return $frame;
    }

    public static function end(array $f, mixed $result): void
    {
        $now = hrtime(true);
        [$label, $id, $struct, $args, $id_hit, $struct_hit, $in_id, $in_struct, $depth, $overhead, $t0] = $f;
        $ns = $now - $t0 - (self::$overhead - $overhead);
        $c = &self::$c[$label];
        self::$in_id = $in_id;
        self::$in_struct = $in_struct;
        self::$depth[$label] = $depth;
        if ($depth === 0) {
            $c['outer_ns'] += $ns;
        }
        $out = is_object($result) || is_array($result) ? self::key($result, true) : var_export($result, true);
        $out = strlen($out) > 32 ? md5($out) : $out;
        foreach (['id' => [$id, $id_hit, $in_id], 'struct' => [$struct, $struct_hit, $in_struct]] as $kind => [$key, $hit, $nested]) {
            if ($hit) {
                $c[$kind . '_hits']++;
                if ((self::$seen[$kind][$label][$key][0] ?? null) === $out) {
                    $c[$kind . '_same']++;
                    if ($nested === 0) {
                        $c[$kind . '_ns'] += $ns;
                    }
                }
                continue;
            }
            if (count(self::$seen[$kind][$label] ?? []) >= self::$window) {
                self::$seen[$kind][$label] = [];
                $c['resets']++;
            }
            // holds the arguments, so that their object ids aren't given to other objects
            self::$seen[$kind][$label][$key] = $kind === 'id' ? [$out, $args] : [$out];
        }
        self::$overhead += hrtime(true) - $now;
    }

    public static function overheadNs(): int
    {
        return self::$overhead;
    }
}
PsalmMemo::$window = (int) (getenv('MEMO_WINDOW') ?: 50000);

register_shutdown_function(static function (): void {
    if (PsalmMemo::$c === []) {
        return;
    }
    $ru = getrusage();
    $cpu = $ru['ru_utime.tv_sec'] + $ru['ru_stime.tv_sec'] + ($ru['ru_utime.tv_usec'] + $ru['ru_stime.tv_usec']) / 1e6;
    $net = $cpu - PsalmMemo::overheadNs() / 1e9;
    $s = sprintf("MEMO cpu %.1f s, without the probe ~%.1f s\n", $cpu, $net);
    $s .= "MEMO | function | calls | time s (%) | same objects | same result | saved s (%) | us/call saved | same ids | same result | saved s (%) | resets |\n";
    uasort(PsalmMemo::$c, static fn(array $a, array $b): int => $b['outer_ns'] <=> $a['outer_ns']);
    foreach (PsalmMemo::$c as $label => $c) {
        $s .= sprintf("MEMO | %s | %d | %.2f (%.1f) | %d (%.0f%%) | %d | %.2f (%.1f) | %.2f | %d (%.0f%%) | %d | %.2f (%.1f) | %d |\n",
            $label, $c['calls'], $c['outer_ns'] / 1e9, $c['outer_ns'] / 1e7 / $net,
            $c['id_hits'], 100 * $c['id_hits'] / $c['calls'], $c['id_same'], $c['id_ns'] / 1e9, $c['id_ns'] / 1e7 / $net,
            $c['id_same'] ? $c['id_ns'] / 1e3 / $c['id_same'] : 0,
            $c['struct_hits'], 100 * $c['struct_hits'] / $c['calls'], $c['struct_same'], $c['struct_ns'] / 1e9,
            $c['struct_ns'] / 1e7 / $net, $c['resets']);
    }
    file_put_contents(getenv('MEMO_OUT') ?: 'php://stderr', $s, FILE_APPEND);
});

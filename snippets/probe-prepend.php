<?php
// Counters the probe patch (snippets/probe-apply.php) calls, written at shutdown to $PROBE_DIR/<checkout dir>-<pid>.json.
// They measure how often each cache candidate gets inputs it already got, and the time those repeats take.

final class PsalmProbe
{
    /** @var array<string, int|float> */
    public static array $c = [];
    /** @var array<string, array{calls: int, ms: float, repeat: int, repeat_same: int, saved_ms: float, loose_same: int, loose_saved_ms: float}> */
    public static array $by_method = [];
    /** strict key => output hash of its first call */
    private static array $mut_first = [];
    /** loose key => delta hash of its first call */
    private static array $mut_loose_first = [];
    /** key without $this type and inputs => delta hash of its first call */
    private static array $mut_nothis_first = [];
    /** label|self => list of distinct $this types */
    public static array $mut_this_types = [];
    /** @var list<array{bool, bool}> per open mutation call: [strict repeat, loose seen] */
    private static array $mut_stack = [];
    /** generator set hash => hits hash of its first walk */
    private static array $gen_first = [];
    /** @var list<string> */
    public static array $gen_hits = [];
    private static ?WeakMap $locations = null;
    private static ?WeakMap $nodes = null;
    /** generator id => sends it is in */
    public static array $gen_ids = [];

    private static function add(string $k, int|float $v = 1): void
    {
        self::$c[$k] = (self::$c[$k] ?? 0) + $v;
    }

    /** @return array{array<string, string>, list<string>, list<string>} */
    private static function snapshot(object $c): array
    {
        $vars = [];
        foreach ($c->vars_in_scope as $k => $t) {
            if (str_starts_with($k, '$this->')) {
                $vars[$k] = $t->getId();
            }
        }
        ksort($vars);
        $poss = [];
        foreach ($c->vars_possibly_in_scope as $k => $_) {
            if (str_starts_with($k, '$this->')) {
                $poss[] = $k;
            }
        }
        sort($poss);
        $im = array_map('strval', array_keys($c->initialized_methods));
        sort($im);
        return [$vars, $poss, $im];
    }

    public static function mutStart(string $class, string $method, object $c): array
    {
        $in = self::snapshot($c);
        $this_t = isset($c->vars_in_scope['$this']) ? $c->vars_in_scope['$this']->getId() : '';
        $label = strtolower($class) . '::' . strtolower($method);
        $loose = $label . '|' . $c->self . '|' . $this_t . '|' . (int) $c->collect_initializations
            . (int) $c->collect_nonprivate_initializations . (int) $c->collect_mutations;
        $strict = $loose . '|' . md5(serialize($in));
        $nothis = $label . '|' . $c->self . '|' . (int) $c->collect_initializations . (int) $c->collect_nonprivate_initializations . (int) $c->collect_mutations;
        self::$mut_this_types[$label . '|' . $c->self][$this_t] = true;
        $ancestor_repeat = $ancestor_loose = false;
        foreach (self::$mut_stack as [$r, $l]) {
            $ancestor_repeat = $ancestor_repeat || $r;
            $ancestor_loose = $ancestor_loose || $l;
        }
        $ancestor_nothis = false;
        foreach (self::$mut_stack as $fr) {
            $ancestor_nothis = $ancestor_nothis || $fr[2];
        }
        self::$mut_stack[] = [isset(self::$mut_first[$strict]), isset(self::$mut_loose_first[$loose]), isset(self::$mut_nothis_first[$nothis])];
        return [$label, $loose, $strict, $in, $ancestor_repeat, $ancestor_loose, hrtime(true), $nothis, $ancestor_nothis];
    }

    public static function mutEnd(array $p, object $c): void
    {
        [$label, $loose, $strict, $in, $ancestor_repeat, $ancestor_loose, $t0, $nothis, $ancestor_nothis] = $p;
        $ms = (hrtime(true) - $t0) / 1e6;
        [$repeat, $loose_seen, $nothis_seen] = array_pop(self::$mut_stack);
        $out = self::snapshot($c);
        $out_hash = md5(serialize($out));
        // what the call changed: $this-> vars added or retyped, possibly-in-scope and initialized methods added
        $delta = md5(serialize([
            array_diff_assoc($out[0], $in[0]),
            array_values(array_diff($out[1], $in[1])),
            array_values(array_diff($out[2], $in[2])),
        ]));

        $m = &self::$by_method[$label];
        $m ??= ['calls' => 0, 'ms' => 0.0, 'repeat' => 0, 'repeat_same' => 0, 'saved_ms' => 0.0, 'loose_same' => 0, 'loose_saved_ms' => 0.0];
        $m['calls']++;
        self::add('mut_calls');
        $m['ms'] += $ms;
        if (!self::$mut_stack) {
            self::add('mut_top_ms', $ms);
        }

        if ($repeat) {
            $m['repeat']++;
            self::add('mut_repeat');
            if (self::$mut_first[$strict] === $out_hash) {
                $m['repeat_same']++;
                self::add('mut_repeat_same');
                if (!$ancestor_repeat) {
                    $m['saved_ms'] += $ms;
                    self::add('mut_saved_ms', $ms);
                }
            } else {
                self::add('mut_repeat_diff');
            }
        } else {
            self::$mut_first[$strict] = $out_hash;
        }

        if ($nothis_seen) {
            if (self::$mut_nothis_first[$nothis] === $delta) {
                self::add('mut_nothis_same');
                if (!$ancestor_nothis) {
                    self::add('mut_nothis_saved_ms', $ms);
                    $m['nothis_saved_ms'] = ($m['nothis_saved_ms'] ?? 0) + $ms;
                }
            } else {
                self::add('mut_nothis_diff');
                $m['nothis_diff'] = ($m['nothis_diff'] ?? 0) + 1;
            }
        } else {
            self::$mut_nothis_first[$nothis] = $delta;
        }

        if ($loose_seen) {
            if (self::$mut_loose_first[$loose] === $delta) {
                $m['loose_same']++;
                self::add('mut_loose_same');
                if (!$ancestor_loose) {
                    $m['loose_saved_ms'] += $ms;
                    self::add('mut_loose_saved_ms', $ms);
                }
            } else {
                self::add('mut_loose_diff');
            }
        } else {
            self::$mut_loose_first[$loose] = $delta;
        }
    }

    public static function genStart(array $generator_ids): array
    {
        $ids = array_keys($generator_ids);
        sort($ids);
        foreach ($ids as $id) {
            self::$gen_ids[$id] = (self::$gen_ids[$id] ?? 0) + 1;
        }
        self::add('gen_ids_sum', count($ids));
        self::$gen_hits = [];
        return [md5(implode("\n", $ids)), hrtime(true)];
    }

    public static function genEnd(array $p, int $searched): void
    {
        [$set, $t0] = $p;
        $ms = (hrtime(true) - $t0) / 1e6;
        $hits = self::$gen_hits;
        sort($hits);
        $hits_hash = md5(implode("\n", $hits));
        self::add('gen_sends');
        self::add('gen_ms', $ms);
        self::add('gen_searched', $searched);
        self::add('gen_links', count($hits));
        if (isset(self::$gen_first[$set])) {
            self::add('gen_repeat');
            self::add('gen_repeat_ms', $ms);
            if (self::$gen_first[$set] === $hits_hash) {
                self::add('gen_repeat_same');
                self::add('gen_repeat_same_ms', $ms);
            }
        } else {
            self::$gen_first[$set] = $hits_hash;
        }
    }

    public static function genTotal(float $ms): void
    {
        self::add('gen_total_ms', $ms);
    }

    public static function node(object $node, mixed $encoded, mixed $existing, int $ns): void
    {
        self::add('node_calls');
        self::$nodes ??= new WeakMap();
        if (isset(self::$nodes[$node])) {
            self::add('node_same_object');
            self::add('node_same_object_ms', $ns / 1e6);
            if (self::$nodes[$node] === $encoded || (is_object($encoded) && self::$nodes[$node] == $encoded)) {
                self::add('node_same_object_same');
            }
        }
        self::$nodes[$node] = $encoded;
        self::add('node_ms', $ns / 1e6);
        if ($existing !== null) {
            self::add('node_present');
            if ($existing === $encoded || (is_object($existing) && $existing == $encoded)) {
                self::add('node_present_same');
                self::add('node_present_same_ms', $ns / 1e6);
            }
        }
    }

    public static function compact(object $location, ?array $state, int $ns): void
    {
        self::$locations ??= new WeakMap();
        self::add('compact_calls');
        self::add('compact_ms', $ns / 1e6);
        $s = serialize($state);
        if (isset(self::$locations[$location])) {
            self::add('compact_repeat');
            if (self::$locations[$location] === $s) {
                self::add('compact_repeat_same');
                self::add('compact_repeat_same_ms', $ns / 1e6);
            }
        } else {
            self::$locations[$location] = $s;
        }
    }
}

register_shutdown_function(static function (): void {
    $dir = getenv('PROBE_DIR');
    if ($dir === false || $dir === '' || (PsalmProbe::$c === [] && PsalmProbe::$by_method === [])) {
        return;
    }
    $ru = getrusage();
    $cpu_ms = ($ru['ru_utime.tv_sec'] + $ru['ru_stime.tv_sec']) * 1000 + ($ru['ru_utime.tv_usec'] + $ru['ru_stime.tv_usec']) / 1000;
    $side = basename(dirname(realpath($_SERVER['argv'][0] ?? '') ?: 'unknown/x'));
    file_put_contents("$dir/$side-" . getmypid() . '.json', json_encode([
        'cpu_ms' => $cpu_ms,
        'counters' => PsalmProbe::$c,
        'by_method' => PsalmProbe::$by_method,
        'gen_distinct_ids' => count(PsalmProbe::$gen_ids),
        'gen_max_sends_per_id' => PsalmProbe::$gen_ids ? max(PsalmProbe::$gen_ids) : 0,
        'this_types' => (static function () { $r = array_map('count', PsalmProbe::$mut_this_types); arsort($r); return array_slice($r, 0, 10, true); })(),
    ], JSON_PRETTY_PRINT));
});

<?php

declare(strict_types=1);

namespace Psalm\Internal;

use Psalm\Context;

/**
 * Diagnostic only (PSALM_MUT_PROBE=<file>): how often FileAnalyzer::getMethodMutations() gets the same input again
 * @internal
 * @psalm-suppress all
 */
final class MutationProbe
{
    public static ?bool $on = null;
    /** @var array<string, array<string, int|float>> */
    public static array $c = [];
    /** @var array<string, array<string, string>> */
    private static array $seen = ['k1' => [], 'k2' => [], 'k3' => [], 'k4' => [], 'k5' => []];
    private static array $stack = [];
    private static int $hit_depth = 0;
    private static array $diffs = [];
    private static array $seen_self = [];
    public static array $pass = ['calls' => 0, 'skipped_first' => 0, 'full' => 0, 'ns' => 0, 'classes' => []];

    public static function on(): bool
    {
        if (self::$on === null) {
            self::$on = (bool) getenv('PSALM_MUT_PROBE');
            if (self::$on) {
                register_shutdown_function([self::class, 'dump']);
            }
        }
        return self::$on;
    }

    private static function state(Context $c, string $self, ?bool $normalize): string|array
    {
        $parts = [];
        foreach ($c->vars_in_scope as $var => $type) {
            if ($var === '$this' || str_starts_with($var, '$this->')) {
                $parts[$var] = $var . '=' . $type->getId() . ($type->possibly_undefined ? 'u' : '')
                    . ($type->from_docblock ? 'd' : '') . (isset($c->vars_possibly_in_scope[$var]) ? 'p' : '');
            }
        }
        foreach ($c->vars_possibly_in_scope as $var => $_) {
            if (str_starts_with($var, '$this->') && !isset($parts[$var])) {
                $parts[$var] = $var . '?';
            }
        }
        ksort($parts);
        if ($normalize === null) {
            return $parts;
        }
        $s = implode(';', $parts);
        return $normalize ? str_ireplace($self, 'SELF', $s) : $s;
    }

    public static function start(string $method_id, Context $c): array
    {
        $t = hrtime(true);
        $self = isset($c->vars_in_scope['$this']) ? preg_replace('/[&<].*/s', '', $c->vars_in_scope['$this']->getId()) : (string) $c->self;
        $k2self = (string) $c->self . '@' . $self;
        $flags = ($c->collect_nonprivate_initializations ? 'N' : '') . '|' . $c->calling_method_id
            . '|' . implode(',', array_keys($c->initialized_methods));
        $k1 = $method_id;
        $k2 = $method_id . '#' . $k2self;
        $k3 = $k2 . '#' . $flags . '#' . self::state($c, $self, false);
        $k4 = $k1 . '#' . str_ireplace($self, 'SELF', $flags) . '#' . self::state($c, $self, true);
        $hits = [];
        foreach (['k1' => $k1, 'k2' => $k2, 'k3' => $k3, 'k4' => $k4] as $n => $k) {
            $hits[$n] = isset(self::$seen[$n][$k]) ? self::$seen[$n][$k] : null;
        }
        $outer_hit = self::$hit_depth > 0;
        if ($hits['k3'] !== null) {
            self::$hit_depth++;
        }
        $k5 = $k1 . '#' . str_ireplace($self, 'SELF', $flags);
        $hits['k5'] = self::$seen['k5'][$k5] ?? null;
        if (getenv("PSALM_MUT_DEBUG")) { fwrite(STDERR, "K5 $k5
"); }
        $frame = [$k1, $k2, $k3, $k4, $hits, $outer_hit, $self, count(self::$stack), $k5, self::state($c, $self, null)];
        self::$stack[] = $frame;
        return [$frame, hrtime(true), $t];
    }

    public static function end(array $f, Context $c): void
    {
        [$frame, $t0, $tin] = $f;
        $ns = hrtime(true) - $t0;
        array_pop(self::$stack);
        [$k1, $k2, $k3, $k4, $hits, $outer_hit, $self, $depth, $k5, $before] = $frame;
        $after = self::state($c, $self, null);
        $delta = [];
        foreach ($after as $v => $d) {
            if (($before[$v] ?? null) !== $d) {
                $delta[] = $d;
            }
        }
        foreach ($before as $v => $d) {
            if (!isset($after[$v])) {
                $delta[] = '-' . $v;
            }
        }
        $out_d = str_ireplace($self, 'SELF', implode(';', $delta));
        $out = self::state($c, $self, false);
        $out_n = self::state($c, $self, true);
        $row = &self::$c['all'];
        $row ??= [];
        $row['calls'] = ($row['calls'] ?? 0) + 1;
        if ($depth === 0) {
            $row['outer_ns'] = ($row['outer_ns'] ?? 0) + $ns;
            $row['outer_calls'] = ($row['outer_calls'] ?? 0) + 1;
        }
        foreach (['k1' => $out, 'k2' => $out, 'k3' => $out, 'k4' => $out_n, 'k5' => $out_d] as $n => $o) {
            if ($hits[$n] !== null) {
                $row[$n . '_hits'] = ($row[$n . '_hits'] ?? 0) + 1;
                if ($hits[$n] !== $o && $n === 'k4' && count(self::$diffs) < 40) {
                    self::$diffs[] = ['key' => $k4, 'self' => $self, 'prev_self' => self::$seen_self[$k4] ?? '', 'prev' => $hits[$n], 'now' => $o];
                }
                if ($hits[$n] === $o) {
                    $row[$n . '_same'] = ($row[$n . '_same'] ?? 0) + 1;
                    if (!$outer_hit || $n !== 'k3') {
                        $row[$n . '_same_ns'] = ($row[$n . '_same_ns'] ?? 0) + $ns;
                    }
                }
            }
        }
        if ($hits['k3'] !== null) {
            self::$hit_depth--;
        }
        self::$seen['k1'][$k1] = $out;
        self::$seen['k2'][$k2] = $out;
        self::$seen['k3'][$k3] = $out;
        self::$seen['k4'][$k4] = $out_n;
        self::$seen_self[$k4] = $self;
        self::$seen['k5'][$k5] = $out_d;
        $m = &self::$c['methods'][$k1];
        $m ??= ['calls' => 0, 'ns' => 0];
        $m['calls']++;
        if ($depth === 0) {
            $m['ns'] += $ns;
        }
    }

    public static function dump(): void
    {
        $out = getenv('PSALM_MUT_PROBE') . '.' . getmypid() . '.json';
        $methods = self::$c['methods'] ?? [];
        uasort($methods, static fn($a, $b) => $b['ns'] <=> $a['ns']);
        $data = [
            'all' => self::$c['all'] ?? [],
            'pass' => self::$pass,
            'distinct' => array_map('count', self::$seen),
            'top_methods' => array_slice($methods, 0, 40, true),
            'diffs' => self::$diffs,
        ];
        $data['pass']['classes'] = count(self::$pass['classes']);
        file_put_contents($out, json_encode($data, JSON_PRETTY_PRINT));
    }
}

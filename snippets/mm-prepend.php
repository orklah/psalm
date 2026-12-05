<?php
// Counters for ClassLikeAnalyzer::getMethodMutations (inserted by snippets/mm-apply.php), written at shutdown to
// $PROBE_DIR/<checkout dir>-<pid>.json. A tree is one outermost call (one class whose initializations are collected):
// a method analyzed again inside the same tree is a "dup".

final class MmProbe
{
    /** @var array<string, int|float> */
    public static array $c = [];
    /** whether the caller that followed the method is inside a loop, set by the patched callers */
    public static ?string $why = null;
    /** label => stats */
    public static array $m = [];
    /** top label => [calls, ms] */
    public static array $top = [];
    /** @var list<array{string, int, float, bool}> label, t0, child ms, dup-or-ancestor-dup */
    private static array $stack = [];
    /** labels analyzed in the current tree => times */
    private static array $tree = [];

    private static function add(string $k, int|float $v = 1): void
    {
        self::$c[$k] = (self::$c[$k] ?? 0) + $v;
    }

    public static function start(string $class, string $method, object $c): array
    {
        $label = strtolower($class) . '::' . strtolower($method);
        if (!self::$stack) {
            self::$tree = [];
        }
        $dup = isset(self::$tree[$label]);
        self::$tree[$label] = (self::$tree[$label] ?? 0) + 1;
        $anc = false;
        foreach (self::$stack as $fr) {
            $anc = $anc || $fr[3];
        }
        $reason = !$dup ? '' : (self::$why ?? 'nocaller');
        self::$why = null;
        self::$stack[] = [$label, hrtime(true), 0.0, $dup || $anc];
        return [$label, $dup, $anc, $reason, count(self::$stack)];
    }

    public static function end(array $p): void
    {
        [$label, $dup, $anc, $reason, $depth] = $p;
        [, $t0, $child] = array_pop(self::$stack);
        $ms = (hrtime(true) - $t0) / 1e6;
        if (self::$stack) {
            self::$stack[count(self::$stack) - 1][2] += $ms;
        } else {
            self::add('top_calls');
            self::add('top_ms', $ms);
            self::$top[$label][0] = (self::$top[$label][0] ?? 0) + 1;
            self::$top[$label][1] = (self::$top[$label][1] ?? 0) + $ms;
        }
        $m = &self::$m[$label];
        $m ??= ['calls' => 0, 'ms' => 0.0, 'self_ms' => 0.0, 'dup' => 0, 'dup_ms' => 0.0];
        $m['calls']++;
        $m['ms'] += $ms;
        $m['self_ms'] += $ms - $child;
        self::add('calls');
        self::add('depth_' . min($depth, 8));
        if ($dup) {
            $m['dup']++;
            self::add('dup');
            self::add('dup_' . $reason);
            if (!$anc) {
                $m['dup_ms'] += $ms;
                self::add('dup_ms', $ms);
                self::add('dup_ms_' . $reason, $ms);
            }
        }
    }
}

register_shutdown_function(static function (): void {
    $dir = getenv('PROBE_DIR');
    if ($dir === false || $dir === '' || MmProbe::$c === []) {
        return;
    }
    $ru = getrusage();
    $cpu_ms = ($ru['ru_utime.tv_sec'] + $ru['ru_stime.tv_sec']) * 1000 + ($ru['ru_utime.tv_usec'] + $ru['ru_stime.tv_usec']) / 1000;
    $side = basename(dirname(realpath($_SERVER['argv'][0] ?? '') ?: 'unknown/x'));
    $m = MmProbe::$m;
    uasort($m, static fn($a, $b) => $b['self_ms'] <=> $a['self_ms']);
    $by_self = array_slice($m, 0, 40, true);
    uasort($m, static fn($a, $b) => $b['dup_ms'] <=> $a['dup_ms']);
    $by_dup = array_slice($m, 0, 40, true);
    $top = MmProbe::$top;
    uasort($top, static fn($a, $b) => $b[1] <=> $a[1]);
    file_put_contents("$dir/$side-" . getmypid() . '.json', json_encode([
        'cpu_ms' => $cpu_ms,
        'counters' => MmProbe::$c,
        'by_self' => $by_self,
        'by_dup' => $by_dup,
        'top' => array_slice($top, 0, 30, true),
    ], JSON_PRETTY_PRINT));
});

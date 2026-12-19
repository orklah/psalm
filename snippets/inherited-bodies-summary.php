<?php
// php inherited-bodies-summary.php <bodies.jsonl>: what each rule would avoid of InheritedMethodTaints
ini_set('memory_limit', '-1');
$rows = [];
foreach (file($argv[1]) as $l) { $r = json_decode($l, true); if (isset($r['class'])) $rows[$r['class'] . ' ' . $r['method']] = $r; }
$sum = fn(array $rs, string $k = 'self_us') => array_sum(array_column($rs, $k)) / 1e6;
printf("bodies %d, distinct methods %d, exclusive %.2f s, of which file setup %.2f s\n", count($rows),
    count(array_unique(array_column($rows, 'method'))), $sum($rows), $sum($rows, 'setup_us'));

// what the body reaches, through the calls on $this: 'prop', 'unknown' (a body not analyzed again), or null
$reach = function (array $r, bool $optimistic, array $seen = []) use (&$reach, $rows): bool {
    if ($r['props'] || in_array('dynamic', $r['flags'], true)) return true;
    if (!$optimistic && array_intersect(['bare', 'static', 'classfn'], $r['flags'])) return true;
    foreach ([...array_values($r['methods']), ...array_values($r['parent_calls'])] as $m) {
        $k = $r['class'] . ' ' . $m;
        if (isset($seen[$k])) continue;
        if (!isset($rows[$k])) { if ($optimistic) continue; return true; }
        if ($reach($rows[$k], $optimistic, $seen + [$k => true])) return true;
    }
    return false;
};
$report = function (string $name, array $rs) use ($sum, $rows): void {
    printf("%-72s %5d bodies (%4.1f %%) %7.2f s (%4.1f %%)\n", $name, count($rs), 100 * count($rs) / count($rows), $sum($rs), 100 * $sum($rs) / $sum($rows));
};
$report('no use of the object', array_filter($rows, fn($r) => !$r['props'] && !$r['methods'] && !$r['parent_calls'] && !$r['flags']));
$report('R1 reaches no $this property, only known bodies', array_filter($rows, fn($r) => !$reach($r, false)));
$report('R1 upper bound (unknown bodies and passed $this ignored)', array_filter($rows, fn($r) => !$reach($r, true)));

// R2: an earlier body of the same method whose object looks the same to it
foreach ([
    'R2 same method already analyzed for another class (ceiling)' => fn($r) => '',
    'R2 + same declarations of what it uses' => fn($r) => json_encode([$r['props'], $r['methods'], $r['parent_calls']]),
    'R2 + same template arguments' => fn($r) => json_encode([$r['props'], $r['methods'], $r['parent_calls'], $r['templates']]),
] as $name => $key) {
    foreach (['' => [], ', $this not passed on, no static' => ['bare', 'static', 'classfn', 'dynamic']] as $suffix => $bad) {
        $seen = []; $hit = [];
        foreach ($rows as $k => $r) {
            if (array_intersect($bad, $r['flags'])) continue;
            $f = $r['method'] . $key($r);
            if (isset($seen[$f])) $hit[$k] = $r; else $seen[$f] = true;
        }
        $report($name . $suffix, $hit);
    }
}
$by = [];
foreach ($rows as $r) { $m = $r['method']; $by[$m]['n'] = ($by[$m]['n'] ?? 0) + 1; $by[$m]['s'] = ($by[$m]['s'] ?? 0) + $r['self_us'] / 1e6; $by[$m]['r'] = $r; }
uasort($by, fn($a, $b) => $b['s'] <=> $a['s']);
echo "\ntop methods: bodies, exclusive s, lines, flags, props, calls\n";
foreach (array_slice($by, 0, 40, true) as $m => $v) {
    printf("%4d %6.2f %4d %s  %s | %s | %s\n", $v['n'], $v['s'], $v['r']['lines'], $m, implode(',', $v['r']['flags']), implode(',', array_keys($v['r']['props'])), implode(',', array_keys($v['r']['methods'])));
}

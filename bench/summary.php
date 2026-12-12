<?php
// Compares time, test names, outcomes and assertion counts of both sides.
$d = [];
foreach (glob($argv[1] . '/time.*.xml') as $f) {
    preg_match('~/time\.(base|head)\.(\d+)\.(.*)\.xml$~', $f, $m);
    $x = @simplexml_load_file($f); if (!$x) { echo "!! unreadable $f\n"; continue; }
    foreach ($x->xpath('//testcase') as $c) {
        $k = $m[3] . ' ' . $c['name'];
        $d[$m[1]][$k]['t'][] = (float) $c['time'];
        $d[$m[1]][$k]['a'] = (int) $c['assertions'];
        $d[$m[1]][$k]['s'] = isset($c->failure) ? 'fail' : (isset($c->error) ? 'error' : (isset($c->skipped) ? 'skipped' : 'ok'));
        $d[$m[1]][$k]['f'] = $m[3];
    }
}
$med = static function (array $a): float { sort($a); return $a[intdiv(count($a), 2)]; };
$b = $d['base'] ?? []; $h = $d['head'] ?? []; $files = []; $case = [];
foreach (['base' => $b, 'head' => $h] as $s => $all) { foreach ($all as $k => $v) {
    $files[$v['f']][$s] = ($files[$v['f']][$s] ?? 0) + $med($v['t']); $files[$v['f']]["n$s"] = ($files[$v['f']]["n$s"] ?? 0) + 1; $files[$v['f']]["a$s"] = ($files[$v['f']]["a$s"] ?? 0) + $v['a'];
} }
$tot = [0, 0];
echo "== Time per file (sum of the median time of each case), cases, assertions: base -> head\n";
foreach ($files as $f => $v) { $tot[0] += $v['base'] ?? 0; $tot[1] += $v['head'] ?? 0;
    printf("%8.2fs -> %8.2fs (%+.1f%%)  cases %d -> %d  assertions %d -> %d  %s\n", $v['base'] ?? 0, $v['head'] ?? 0, 100 * (($v['head'] ?? 0) / max(0.001, $v['base'] ?? 0) - 1), $v['nbase'] ?? 0, $v['nhead'] ?? 0, $v['abase'] ?? 0, $v['ahead'] ?? 0, $f); }
printf("%8.2fs -> %8.2fs (%+.1f%%)  TOTAL\n", $tot[0], $tot[1], 100 * ($tot[1] / max(0.001, $tot[0]) - 1));
foreach (array_diff_key($b, $h) as $k => $_) { echo "GONE IN HEAD: $k\n"; }
foreach (array_diff_key($h, $b) as $k => $_) { echo "NEW IN HEAD: $k\n"; }
foreach (array_intersect_key($b, $h) as $k => $v) { if ($v['s'] !== $h[$k]['s'] || $v['a'] !== $h[$k]['a']) { echo "CHANGED: $k: {$v['s']}/{$v['a']} assertions -> {$h[$k]['s']}/{$h[$k]['a']}\n"; }
    $case[$k] = [$med($v['t']), $med($h[$k]['t'])]; }
uasort($case, static fn($x, $y) => $y[0] <=> $x[0]);
echo "\n== Slowest cases (base -> head)\n"; foreach (array_slice($case, 0, 60, true) as $k => [$x, $y]) { printf("%7.3f -> %7.3f %s\n", $x, $y, substr($k, 0, 200)); }

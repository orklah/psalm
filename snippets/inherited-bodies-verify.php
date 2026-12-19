<?php
// php inherited-bodies-verify.php <bodies.jsonl>: of the bodies a replay would skip, those whose graph is the same as
// the one of the first class but for the name of the class, per eligibility rule
ini_set('memory_limit', '-1');
$rows = [];
foreach (file($argv[1]) as $l) { $r = json_decode($l, true); if (isset($r['hash'])) $rows[] = $r; }
$all = array_sum(array_column($rows, 'self_us')) / 1e6;
printf("bodies %d, exclusive %.2f s, merge of the separate graphs %.2f s, nodes %d\n", count($rows), $all,
    array_sum(array_column($rows, 'merge_us')) / 1e6, array_sum(array_column(array_column($rows, 'counts'), 0)));
$object = fn($r) => array_intersect(['bare', 'static', 'classfn', 'dynamic'], $r['flags']);
$rules = [
    'any body' => fn($r) => true,
    'same uses' => fn($r) => true,
    '+ $this not passed on' => fn($r) => !$object($r),
    '+ no static type' => fn($r) => !$object($r) && !$r['static_types'],
    '+ leaf class' => fn($r) => !$object($r) && !$r['static_types'] && $r['leaf'],
    'same uses + leaf class only' => fn($r) => $r['leaf'],
];
foreach ($rules as $name => $ok) {
    $first = []; $n = $same = $bad = 0; $s = $bad_s = $m = 0.0; $bad_methods = [];
    foreach ($rows as $r) {
        if (!$ok($r)) continue;
        $k = $r['method'] . ($name === 'any body' ? '' : json_encode([$r['props'], $r['methods'], $r['parent_calls'], $r['templates']]));
        if (!isset($first[$k])) { $first[$k] = $r; continue; }
        $n++;
        if ($first[$k]['hash'] === $r['hash'] && $first[$k]['requests'] == $r['requests']) { $same++; $s += $r['self_us'] / 1e6; $m += $r['merge_us'] / 1e6; }
        else { $bad++; $bad_s += $r['self_us'] / 1e6; $bad_methods[$r['method']] = ($bad_methods[$r['method']] ?? 0) + 1; }
    }
    arsort($bad_methods);
    printf("%-30s replayable %5d: same graph %5d %6.2f s (merge %.2f s), different %5d %6.2f s  %s\n", $name, $n, $same, $s, $m, $bad, $bad_s,
        $name === 'any body' ? '' : implode(' ', array_map(fn($a, $b) => "$a=$b", array_keys(array_slice($bad_methods, 0, 8)), array_slice($bad_methods, 0, 8))));
}

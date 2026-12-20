<?php
// php inherited-bodies-causes.php <bodies.jsonl>: why the graph of a body differs from the one of the first class with
// the same declarations of what the body uses. A cause counts if the graphs are the same without its lines.
ini_set('memory_limit', '-1');
$first = $n = $s = [];
$rows = [];
foreach (file($argv[1]) as $l) { $r = json_decode($l, true); if (isset($r['hash'])) $rows[] = $r; }
printf("merge of the separate graphs: %.2f s\n", array_sum(array_column($rows, 'merge_us')) / 1e6);
foreach ($rows as $r) {
    $k = $r['method'] . json_encode([$r['props'], $r['methods'], $r['parent_calls'], $r['templates']]);
    if (!isset($first[$k])) { $first[$k] = $r; continue; }
    $f = $first[$k];
    $c = $f['hash'] === $r['hash'] ? 'same graph' : 'other';
    foreach (['ancestors', 'subclasses', 'siblings', 'rest'] as $x) if ($c === 'other' && $f["hash_$x"] === $r["hash_$x"]) $c = $x === 'rest' ? 'several of them' : "only $x";
    $n[$c] = ($n[$c] ?? 0) + 1; $s[$c] = ($s[$c] ?? 0) + $r['self_us'] / 1e6;
}
arsort($n);
foreach ($n as $c => $x) printf("%-18s %5d bodies %6.2f s\n", $c, $x, $s[$c]);
// the replay: leaf classes with the same parent
$first = []; $n = [];
foreach ($rows as $r) {
    if (!$r['leaf']) continue;
    $strict = !$r['static_types'] && !array_intersect(['bare', 'static', 'classfn', 'dynamic'], $r['flags']);
    $k = $r['method'] . json_encode([$r['props'], $r['methods'], $r['parent_calls'], $r['templates'], $r['parent'], $r['final']]);
    if (!isset($first[$k])) { $first[$k] = $r; continue; }
    $f = $first[$k];
    $c = ($strict ? 'strict ' : 'loose only ') . ($f['hash'] === $r['hash'] ? 'same' : ($f['hash_siblings'] === $r['hash_siblings'] ? 'siblings' : 'DIFFERENT'));
    $n[$c] = ($n[$c] ?? 0) + 1;
    if (str_contains($c, 'DIFFERENT')) $bad[] = "$c {$r['method']}: {$f['class']} / {$r['class']}";
}
ksort($n); echo "\nleaf classes with the same parent: "; foreach ($n as $c => $x) echo "$c $x; ";
echo "\n", implode("\n", array_slice($bad ?? [], 0, 60)), "\n";

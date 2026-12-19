<?php
// Sums the census of patch.php: per rule, the passes and the time it would save
$p = [];
foreach (file($argv[1]) as $line) { $c = json_decode($line, true); if ($c) { $p[$c['id']] = $c; } }
$kids = [];
foreach ($p as $id => $c) { $kids[$c['in'] ?? -1][] = $id; }
$top = 0; foreach ($kids[-1] ?? [] as $id) { $top += $p[$id]['ms']; }
printf("%d data flow passes, %.1f s\n", count($p), $top / 1000);
$skip = [
    'no new path in hindsight' => fn($c) => $c['edges'] === 0,
    'unread' => fn($c) => !$c['needed']['unread'],
    'origin' => fn($c) => !$c['needed']['origin'],
    'both' => fn($c) => !$c['needed']['both'],
];
foreach ($skip as $name => $f) {
    $n = 0; $wrong = 0; $ms = 0;
    $walk = function (int $id) use (&$walk, &$ms, $f, $p, $kids) {
        if ($f($p[$id])) { $ms += $p[$id]['ms']; return; }
        foreach ($kids[$id] ?? [] as $k) { $walk($k); }
    };
    foreach ($kids[-1] ?? [] as $id) { $walk($id); }
    foreach ($p as $c) { if ($f($c)) { $n++; if ($c['edges']) { $wrong++; } } }
    printf("%-26s skips %5d (%2d %%), %6.1f s; %d of them added paths\n", $name, $n, 100 * $n / max(1, count($p)), $ms / 1000, $wrong);
}
$why = []; $types = []; $ex = [];
foreach ($p as $c) {
    if (!$c['needed']['both']) { if ($c['edges'] && count($ex) < 15) { $ex[] = "$c[at] edges=$c[edges] " . json_encode($c['vars']); } continue; }
    $seen = [];
    foreach ($c['vars'] as [$v, $t, $unread, $o]) {
        if ($unread || $o === null) { continue; }
        $k = preg_replace(['/ from .*/', '/ specialized in .*/', '/\$\w+/', '/#\d+/'], ['', ' (spec)', '$v', '#n'], $o);
        if (isset($seen[$k])) { continue; }
        $seen[$k] = true;
        $why[$k] = ($why[$k] ?? 0) + 1;
    }
    $t = implode(',', array_unique(array_map(fn($v) => preg_replace('/[<{(].*/', '', $v[1]), array_filter($c['vars'], fn($v) => !$v[2] && $v[3] !== null))));
    $types[$t] = ($types[$t] ?? 0) + $c['ms'];
}
arsort($why); arsort($types);
echo "\nforeign origins of the passes still needed (number of passes):\n";
foreach (array_slice($why, 0, 25) as $k => $n) { echo "  $n $k\n"; }
echo "\ntypes of the variables needing them (ms, nested counted twice):\n";
foreach (array_slice($types, 0, 25) as $k => $n) { printf("  %d %s\n", $n, $k); }
echo "\nskipped by both, though they added paths:\n  ", implode("\n  ", $ex), "\n";
$edges = 0; $needless = 0; foreach ($p as $c) { if ($c['needed']['both']) { $c['edges'] ? $edges++ : $needless++; } }
echo "\nneeded by both: $edges added paths, $needless added none\n";
usort($p, fn($a, $b) => $b['ms'] <=> $a['ms']);
echo "\nlongest:\n";
foreach (array_slice($p, 0, 15) as $c) { printf("  %6.0f ms %s edges=%d %s %s\n", $c['ms'], $c['at'], $c['edges'], json_encode($c['needed']), substr(json_encode($c['vars']), 0, 300)); }

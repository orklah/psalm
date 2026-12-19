<?php
// Sums the census of patch2.php: per rule, the passes and the time it would save
$p = [];
foreach (file($argv[1]) ?: exit(1) as $line) { $c = json_decode($line, true); if ($c) { $p[$c['id']] = $c; } }
$kids = [];
foreach ($p as $id => $c) { $kids[$c['in'] ?? -1][] = $id; }
$top = 0; foreach ($kids[-1] ?? [] as $id) { $top += $p[$id]['ms']; }
printf("%d data flow passes, %.1f s\n", count($p), $top / 1000);
$skip = ['no new path in hindsight' => fn($c) => $c['edges'] === 0];
foreach (['fresh', 'linked', 'fl', 'fa'] as $r) { $skip[$r] = fn($c) => !$c['needed'][$r]; }
foreach ($skip as $name => $f) {
    $n = 0; $wrong = []; $ms = 0;
    $walk = function (int $id) use (&$walk, &$ms, $f, $p, $kids) {
        if ($f($p[$id])) { $ms += $p[$id]['ms']; return; }
        foreach ($kids[$id] ?? [] as $k) { $walk($k); }
    };
    foreach ($kids[-1] ?? [] as $id) { $walk($id); }
    foreach ($p as $c) { if ($f($c)) { $n++; if ($c['edges']) { $wrong[] = $c; } } }
    printf("%-26s skips %5d (%2d %%), %6.1f s; %d of them added paths\n", $name, $n, 100 * $n / max(1, count($p)), $ms / 1000, count($wrong));
    foreach (array_slice($wrong, 0, 8) as $c) { echo "    $c[at] edges=$c[edges] ", substr(json_encode($c['vars']), 0, 300), "\n"; }
}
usort($p, fn($a, $b) => $b['ms'] <=> $a['ms']);
echo "\nlongest still needed by fl:\n";
foreach (array_slice(array_filter($p, fn($c) => $c['needed']['fl']), 0, 12) as $c) { printf("  %6.0f ms %s edges=%d fa=%d %s\n", $c['ms'], $c['at'], $c['edges'], $c['needed']['fa'], substr(json_encode($c['vars']), 0, 350)); }

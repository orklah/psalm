<?php
// Usage: php read.php <prefix>: sums the processes, prints the shares and the tops.
ini_set('memory_limit', '-1'); $k = $f = $b = $r = []; $total = 0; $root = getcwd() . '/project/';
foreach (glob($argv[1] . '.*.tsv') as $p) foreach (file($p, FILE_IGNORE_NEW_LINES) as $l) {
    [$s, $t, $n, $ns, $c] = explode("\t", $l); $n = str_replace($root, '', $n);
    if ($s === 'root') { $r[$n][0] = ($r[$n][0] ?? 0) + $ns; $r[$n][1] = ($r[$n][1] ?? 0) + $c; continue; }
    $total += $ns; $x = &$k["$s $t"]; $x ??= [0, 0]; $x[0] += $ns; $x[1] += $c; unset($x);
    $file = explode('::', $n)[0]; $x = &$f[$file]; $x ??= [0, 0]; $x[0] += $ns; $x[1] += $t === 'top' ? $c : 0; unset($x);
    if ($t === 'body') { $x = &$b[$n]; $x ??= [0, 0]; $x[0] += $ns; $x[1] += $c; unset($x); }
}
if (!$total) exit("nothing\n"); printf("total %.0f s of analysis (sum of the processes)\n", $total / 1e9); ksort($k);
foreach ($k as $n => [$t, $c]) printf("  %-9s %8.1f s %5.1f%% %9d times\n", $n, $t / 1e9, 100 * $t / $total, $c);
foreach (['files' => $f, 'bodies' => $b, 'roots (includes made)' => $r] as $h => $a) { arsort($a); echo "top $h\n"; foreach (array_slice($a, 0, 12, true) as $n => [$t, $c]) printf("  %8.1f s %5.1f%% %7d  %s\n", $t / 1e9, 100 * $t / $total, $c, $n); }

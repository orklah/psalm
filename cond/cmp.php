<?php
// Compares two JSON reports, function by function, with or without the taint traces
[, $src, $a, $b] = $argv; $of = []; $cur = '-';
foreach (file($src) as $i => $l) { if (preg_match('/class (C\d+) /', $l, $m)) { $cur = $m[1]; } $of[$i + 1] = $cur; }
$load = function (string $f) use ($of): array { $o = []; foreach (json_decode((string) @file_get_contents($f), true) ?? exit("NO REPORT $f\n") as $i) {
    $tr = $i['taint_trace'] ?? null; $tr = $tr ? md5(json_encode(array_map(fn($t) => [$t['line_from'] ?? 0, $t['column_from'] ?? 0, $t['label'] ?? ''], $tr))) : '';
    $o[$of[$i['line_from']]]["$i[line_from]:$i[column_from]-$i[column_to] $i[type] $i[message] $tr"] = true; } return $o; };
$x = $load($a); $y = $load($b); $bad = 0; $t = [];
foreach ($x + $y as $fn => $_) { $m = array_diff_key($x[$fn] ?? [], $y[$fn] ?? []); $p = array_diff_key($y[$fn] ?? [], $x[$fn] ?? []); if (!$m && !$p) { continue; }
    $bad++; echo "DIFF $fn\n"; foreach (['-' => $m, '+' => $p] as $s => $is) { foreach ($is as $k => $_) { echo "  $s ", substr($k, 0, 260), "\n"; $n = explode(' ', $k)[1]; $t["$s$n"] = ($t["$s$n"] ?? 0) + 1; } } }
echo "SUMMARY ", array_sum(array_map('count', $x)), " issues in ", count($x), " functions, $bad functions differ ", json_encode($t), "\n";

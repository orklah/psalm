<?php
// Compares two JSON reports, function by function
[, $src, $a, $b] = $argv;
$lines = file($src); $of = []; $cur = '-';
foreach ($lines as $i => $l) { if (preg_match('/^function (\w+)/', $l, $m)) { $cur = $m[1]; } $of[$i + 1] = $cur; }
$load = function (string $f) use ($of): array { $o = []; foreach (json_decode(file_get_contents($f), true) ?? exit("no report $f\n") as $i) { $o[$of[$i['line_from']]]["$i[line_from]:$i[column_from] $i[type] $i[message]"] = true; } return $o; };
$x = $load($a); $y = $load($b); $bad = 0; $t = [];
foreach ($x + $y as $fn => $_) {
    $minus = array_diff_key($x[$fn] ?? [], $y[$fn] ?? []); $plus = array_diff_key($y[$fn] ?? [], $x[$fn] ?? []);
    if (!$minus && !$plus) { continue; }
    $bad++; echo "DIFF $fn\n";
    foreach (['-' => $minus, '+' => $plus] as $s => $is) { foreach ($is as $k => $_) { echo "  $s ", substr($k, 0, 220), "\n"; $n = explode(' ', $k)[1]; $t["$s$n"] = ($t["$s$n"] ?? 0) + 1; } }
}
echo "SUMMARY ", array_sum(array_map('count', $x)), " issues in ", count($x), " functions, $bad functions differ ", json_encode($t), "\n";

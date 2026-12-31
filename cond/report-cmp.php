<?php
// Compares two JSON reports of a project, taint traces included, whatever the order
[, $a, $b] = $argv;
$load = function (string $f): array { $o = []; $traced = 0;
    foreach (json_decode((string) file_get_contents($f), true, 512, JSON_THROW_ON_ERROR) as $i) {
        $clean = fn(string $s): string => str_replace(['psalm-base', 'psalm-head'], 'psalm', $s);
        $t = array_map(fn(array $n): array => [$clean($n['file_name'] ?? ''), $n['line_from'] ?? 0, $n['column_from'] ?? 0, $n['label'] ?? '', $n['entry_path_type'] ?? ''], $i['taint_trace'] ?? []);
        $traced += $t !== [] ? 1 : 0;
        $k = $clean("$i[file_name]:$i[line_from]:$i[column_from]-$i[column_to] $i[severity] $i[type] $i[message]"); $o[$k][] = $t; }
    foreach ($o as &$ts) { sort($ts); } unset($ts);
    echo basename($f), ': ', array_sum(array_map('count', $o)), " issues, $traced with a trace\n"; return $o; };
$x = $load($a); $y = $load($b);
$minus = array_diff_key($x, $y); $plus = array_diff_key($y, $x); $traces = array_filter(array_intersect_key($x, $y), fn($t, $k) => $t !== $y[$k], ARRAY_FILTER_USE_BOTH);
echo 'RESULT -', count($minus), ' +', count($plus), ' traces changed ', count($traces), "\n";
foreach (['-' => $minus, '+' => $plus, 'T' => $traces] as $s => $l) { foreach (array_slice(array_keys($l), 0, 40) as $k) { echo "$s ", substr($k, 0, 300), "\n"; } }

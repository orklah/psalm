<?php
// Usage: php taints.php <report.json> <out.json> <project dir>: the distinct places of the taints, each with the sources and the traces that reach it.
$places = []; $n = []; $root = rtrim($argv[3], '/') . '/';
$c = static fn($s) => substr(preg_replace('~\s+~', ' ', trim((string) $s)), 0, 300);
$node = static fn(array $t) => ['label' => $t['label'] ?? '', 'type' => $t['entry_path_type'] ?? '', 'at' => isset($t['file_name']) ? str_replace($root, '', $t['file_name']) . ':' . $t['line_from'] . ':' . $t['column_from'] : '', 'code' => $c($t['snippet'] ?? '')];
foreach (json_decode(file_get_contents($argv[1]), true, 512, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) as $i) {
    if (!str_starts_with($i['type'], 'Tainted')) continue;
    $k = "$i[type] $i[file_name]:$i[line_from]:$i[column_from]"; $n[$i['type']] = ($n[$i['type']] ?? 0) + 1;
    $places[$k] ??= ['type' => $i['type'], 'at' => "$i[file_name]:$i[line_from]:$i[column_from]", 'message' => $c($i['message']), 'code' => $c($i['snippet'] ?? ''), 'reports' => 0, 'traces' => []];
    $places[$k]['reports']++;
    $t = array_map($node, $i['taint_trace'] ?? []);
    if (count($places[$k]['traces']) < 6) $places[$k]['traces'][] = $t;
}
arsort($n); file_put_contents($argv[2], json_encode(array_values($places), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
echo count($places), ' places, ', array_sum($n), ' reports ', json_encode($n), "\n";

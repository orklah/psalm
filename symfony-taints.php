<?php
// php symfony-taints.php <report.json> <out.json> <root>: every taint with one trace per source, by place
ini_set('memory_limit', '-1');
$root = rtrim($argv[3], '/') . '/';
$c = static fn($s) => substr(preg_replace('~\s+~', ' ', trim((string) $s)), 0, 300);
$node = static fn(array $t) => ['label' => $t['label'] ?? '', 'type' => $t['entry_path_type'] ?? '', 'at' => isset($t['file_name']) ? str_replace($root, '', $t['file_name']) . ':' . $t['line_from'] . ':' . $t['column_from'] : '', 'code' => $c($t['snippet'] ?? '')];
$p = [];
foreach (json_decode(file_get_contents($argv[1]), true, 512, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) as $i) {
    if (!str_starts_with($i['type'], 'Tainted')) continue;
    $at = "$i[file_name]:$i[line_from]";
    $t = array_map($node, $i['taint_trace'] ?? []);
    $p[$at]['types'][$i['type']] = ($p[$at]['types'][$i['type']] ?? 0) + 1;
    $k = $i['type'] . '|' . ($t[0]['label'] ?? '') . '|' . ($t[0]['at'] ?? '');
    $p[$at]['traces'][$k] = $t;
}
ksort($p);
file_put_contents($argv[2], json_encode($p, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
echo count($p), " places\n";

<?php
// Usage: php compact.php <report.json> <out.tsv>: one line per error.
$n = []; $o = fopen($argv[2], 'w');
$c = static fn($s) => preg_replace('~\s+~', ' ', trim((string) $s));
foreach (json_decode(file_get_contents($argv[1]), true, 512, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) as $i) {
    if ($i['severity'] !== 'error') continue;
    $n[$i['type']] = ($n[$i['type']] ?? 0) + 1;
    fwrite($o, implode("\t", [$i['type'], $i['error_level'] ?? '', $i['file_name'] . ':' . $i['line_from'] . ':' . $i['column_from'], $c($i['message']), substr($c($i['snippet'] ?? ''), 0, 400), substr($c($i['selected_text'] ?? ''), 0, 200)]) . "\n");
}
arsort($n); echo array_sum($n), " errors ", json_encode(array_slice($n, 0, 15)), "\n";

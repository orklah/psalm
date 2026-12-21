<?php
// php sorted-report.php <report.json>: one line per issue, sorted
$lines = array_map(static fn(array $i): string => json_encode($i), json_decode(file_get_contents($argv[1]), true));
sort($lines);
echo implode("\n", $lines), "\n";
<?php
// php count.php report.json places.txt: prints "type count" lines, writes the distinct places
ini_set('memory_limit', '-1');
$c = $places = [];
foreach (json_decode(file_get_contents($argv[1]), true) as $i) {
    $c[$i['type']] = ($c[$i['type']] ?? 0) + 1;
    $places[$i['type'] . ' ' . $i['file_name'] . ':' . $i['line_from'] . ':' . $i['column_from']] = 1;
}
ksort($c);
ksort($places);
file_put_contents($argv[2], implode("\n", array_keys($places)) . "\n");
foreach ($c as $t => $n) {
    echo "$t $n\n";
}

<?php

$total = [];

foreach (glob($argv[1] . '/counts-*.json') as $file) {
    foreach (json_decode(file_get_contents($file), true) as $outcome => $count) {
        $total[$outcome] = ($total[$outcome] ?? 0) + $count;
    }
}

echo 'COUNTS ', json_encode($total), ' from ', count(glob($argv[1] . '/counts-*.json')), " processes\n";
$lines = is_file($argv[1] . '/yes.log') ? array_count_values(file($argv[1] . '/yes.log', FILE_IGNORE_NEW_LINES)) : [];
arsort($lines);
echo 'DISTINCT YES ', count($lines), "\n";

foreach (array_slice($lines, 0, 150, true) as $line => $count) {
    echo 'YES ', $count, 'x ', mb_strimwidth($line, 0, 900, '...'), "\n";
}

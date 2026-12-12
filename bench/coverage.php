<?php
$c = [];
foreach (glob($argv[1] . '/clover.*.xml') as $f) {
    preg_match('~/clover\.(base|head)\.~', $f, $m);
    foreach (simplexml_load_file($f)->xpath('//file') as $x) { $n = preg_replace('~^.*?/(?:base|head)/src/~', 'src/', (string) $x['name']);
        foreach ($x->line as $l) { if ((string) $l['type'] !== 'method' && (int) $l['count'] > 0) { $c[$m[1]]["$n:" . $l['num']] = true; } } }
}
$b = $c['base'] ?? []; $h = $c['head'] ?? []; $lost = array_diff_key($b, $h); $new = array_diff_key($h, $b);
printf("\n== Coverage of src/: base %d lines, head %d lines, lost %d, new %d (line numbers shift if src/ differs)\n", count($b), count($h), count($lost), count($new));
foreach (array_slice(array_keys($lost), 0, 400) as $k) { echo "LOST $k\n"; }

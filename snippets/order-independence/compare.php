<?php
// compare.php <dir of the sorted outputs> <prefix to strip>: every variant against `base`; writes <dir>/diff.json.
// An issue is a line of the emacs format. The parts of a split are merged before the comparison.
[, $dir, $prefix] = $argv;
$load = static function (string $f) use ($prefix): array {
    $out = [];
    foreach (file($f, FILE_IGNORE_NEW_LINES) as $l) $out[str_replace($prefix, '', $l)] = true;
    return $out;
};
$key = static fn(string $l): array => preg_match('~^(.*?:\d+:\d+):\s*(\w+) - (?:(\w+): )?(.*)$~s', $l, $m)
    ? [$m[1], $m[3] ?: '?', $m[4]]
    : [$l, '?', ''];
$sets = $parts = $failed = [];
foreach (glob("$dir/*.issues") as $f) {
    $n = basename($f, '.issues');
    if (!is_file("$dir/$n.ok")) { $failed[] = $n; continue; }
    if (str_starts_with($n, 'part-')) $parts[$n] = $f; else $sets[$n] = $load($f);
}
if ($failed) echo 'FAILED runs: ' . implode(' ', $failed) . "\n";
if (!isset($sets['base'])) { echo "NO BASE\n"; exit(1); }
$expected = is_file("$dir/parts-expected") ? (int) file_get_contents("$dir/parts-expected") : 0;
if ($expected && count($parts) === $expected) {
    $sets['parts'] = [];
    foreach ($parts as $f) $sets['parts'] += $load($f);
} elseif ($expected) {
    echo 'PARTS incomplete: ' . count($parts) . "/$expected\n";
}
$base = $sets['base'];
unset($sets['base']);
printf("base: %d distinct lines\n", count($base));
$all = [];
foreach ($sets as $n => $s) {
    $lost = array_keys(array_diff_key($base, $s));
    $new = array_keys(array_diff_key($s, $base));
    $places = [];
    foreach ($lost as $l) { [$p, $t] = $key($l); $places["$p $t"]['-'][] = $l; }
    foreach ($new as $l) { [$p, $t] = $key($l); $places["$p $t"]['+'][] = $l; }
    $msg = count(array_filter($places, static fn($x) => isset($x['-'], $x['+'])));
    printf("%-10s %6d lines  -%d +%d  at %d places, %d of them only another message\n",
        $n, count($s), count($lost), count($new), count($places), $msg);
    foreach ($places as $k => $x) {
        $all[$k]['variants'][] = $n;
        $all[$k]['ex'] ??= $x;
    }
}
$types = [];
foreach ($all as $k => $x) { $t = substr(strrchr($k, ' '), 1); $types[$t] = ($types[$t] ?? 0) + 1; }
arsort($types);
printf("TOTAL %d places vary; by type: %s\n", count($all), json_encode($types));
file_put_contents("$dir/diff.json", json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
$i = 0;
foreach ($all as $k => $x) {
    if (++$i > 40) break;
    echo "* $k [" . implode(',', $x['variants']) . "]\n";
    foreach ($x['ex'] as $sign => $ls) foreach (array_slice($ls, 0, 2) as $l) echo "    $sign " . substr($l, 0, 400) . "\n";
}

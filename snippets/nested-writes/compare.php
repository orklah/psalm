<?php
// compare.php <out>: CPU of base-1/base-2 against head-1/head-2, files that changed most, issues that differ.
$out = $argv[1];
$files = $total = $issues = $ops = [];
foreach (['base-1', 'head-1', 'head-2', 'base-2'] as $name) {
    $p = json_decode(file_get_contents("$out/$name.profile.json"), true);
    $side = substr($name, 0, 4);
    foreach ($p['files'] as $f) {
        $ops[$name][$f['op']] = ($ops[$name][$f['op']] ?? 0) + $f['cpu_us'] / 1e6;
        if ($f['op'] === 'analyze' || $f['op'] === 'analysis') {
            $files[$f['path']][$side][] = $f['cpu_us'] / 1e6;
        }
    }
    preg_match('/Maximum resident set size.*: (\d+)/', $t = file_get_contents("$out/$name.time"), $m);
    preg_match('/User time.*: ([\d.]+)/', $t, $u);
    printf("%s: user %.1f s, rss %d MB, files %s\n", $name, $u[1], $m[1] / 1024, json_encode(array_map(fn($x) => round($x, 2), $ops[$name])));
    foreach (json_decode(file_get_contents("$out/$name.report.json"), true) as $i) {
        $issues[$name][] = "$i[type] $i[file_path]:$i[line_from]:$i[column_from] $i[message]";
    }
    sort($issues[$name]);
}
$d = [];
foreach ($files as $path => $s) {
    if (isset($s['base'], $s['head'])) $d[$path] = [min($s['base']), min($s['head'])];
}
uasort($d, fn($a, $b) => ($a[1] - $a[0]) <=> ($b[1] - $b[0]));
$show = fn(array $x) => array_map(fn($p, $v) => printf("  %6.2f -> %6.2f  %s\n", $v[0], $v[1], $p), array_keys($x), $x);
echo "faster\n"; $show(array_slice($d, 0, 15, true));
echo "slower\n"; $show(array_slice($d, -8, null, true));
foreach (['base-2', 'head-1', 'head-2'] as $name) {
    $gone = array_diff($issues['base-1'], $issues[$name]); $new = array_diff($issues[$name], $issues['base-1']);
    printf("issues %s: %d, %d gone, %d new\n", $name, count($issues[$name]), count($gone), count($new));
    foreach (array_slice($gone, 0, 25) as $i) echo '  - ', substr($i, 0, 400), "\n";
    foreach (array_slice($new, 0, 25) as $i) echo '  + ', substr($i, 0, 400), "\n";
}

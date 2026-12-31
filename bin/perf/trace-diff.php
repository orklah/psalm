<?php
// php trace-diff.php <base report> <head report> <project> <base psalm> <head psalm> <name>: every issue with all its fields, traces included
ini_set('memory_limit', '-1');
[, $b, $h, $proj, $bd, $hd, $name] = $argv;
$load = static function (string $f) use ($proj): array {
    $o = [];
    foreach (json_decode(file_get_contents($f), true, 512, JSON_THROW_ON_ERROR) as $i) {
        $k = preg_replace('~"[^"\\\\]*/psalm-(?:base|head)/~', '"PSALM/', str_replace($proj . '/', '', json_encode($i, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)));
        $o[$k] = ($o[$k] ?? 0) + 1;
    }
    return $o;
};
$x = $load($b);
$y = $load($h);
$taints = static fn(array $a): int => count(array_filter(array_keys($a), static fn(string $k): bool => str_contains($k, '"type":"Tainted')));
$gone = array_diff_key($x, $y);
$new = array_diff_key($y, $x);
printf("TRACES %s: %d issues (%d taints) base, %d (%d) head; only base %d, only head %d; same order: %s\n", $name, array_sum($x), $taints($x), array_sum($y), $taints($y), count($gone), count($new), array_keys($x) === array_keys($y) ? 'yes' : 'no');
$place = static fn(string $k): string => implode(' ', array_map(static fn(string $f) => json_decode($k, true)[$f] ?? '', ['type', 'file_name', 'line_from', 'column_from']));
$gp = array_unique(array_map($place, array_keys($gone)));
$np = array_unique(array_map($place, array_keys($new)));
$allx = array_flip(array_map($place, array_keys($x)));
$ally = array_flip(array_map($place, array_keys($y)));
foreach ($gp as $p) if (!isset($ally[$p])) echo "  PLACE LOST $p\n";
foreach ($np as $p) if (!isset($allx[$p])) echo "  PLACE NEW $p\n";
foreach (array_slice(array_keys($gone), 0, 3) as $k) echo '  - ', substr($k, 0, 3000), "\n";
foreach (array_slice(array_keys($new), 0, 3) as $k) echo '  + ', substr($k, 0, 3000), "\n";

<?php
// php inherited-bodies-ab.php <dir>: user CPU, memory and issue differences of <mode>-<rep>.{time,json.gz}
ini_set('memory_limit', '-1');
$key = fn(array $i): string => "{$i['file_name']}:{$i['line_from']}:{$i['column_from']} {$i['type']} {$i['message']}";
foreach (['off', 'strict', 'loose'] as $m) {
    if (!glob("$argv[1]/$m-*.time")) continue;
    $u = $w = $k = [];
    foreach (glob("$argv[1]/$m-*.time") as $f) { [$a, $b, $c] = explode(' ', trim((string) array_slice(file($f), -1)[0])); $w[] = (float) $a; $u[] = (float) $b; $k[] = (int) $c; }
    sort($u); $med = $u[intdiv(count($u) - 1, 2)] ?? 0.0;
    $base ??= array_sum($u) / max(1, count($u));
    $iss = array_count_values(array_map($key, json_decode((string) gzdecode((string) file_get_contents("$argv[1]/$m-1.json.gz")), true) ?: []));
    $ref ??= $iss; $d = [];
    foreach ($ref + $iss as $i => $_) if ($x = ($iss[$i] ?? 0) - ($ref[$i] ?? 0)) $d[] = sprintf('%+d %s', $x, substr($i, 0, 200));
    printf("%-7s user %s s, mean %+.2f %%, max RSS %d MB, issues %d, differences %d\n", $m, implode(' ', $u), 100 * (array_sum($u) / count($u) - $base) / $base, max($k) / 1024, array_sum($iss), count($d));
    echo implode("\n", array_slice($d, 0, 25)), $d ? "\n" : '';
}

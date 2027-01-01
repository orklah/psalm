<?php
// php oracle.php <fuzz file> <base.json> <head.json>: runs the functions, and checks what the variables hold at each
// @psalm-trace against the traced types
error_reporting(0); mt_srand(7);
[, $src, $bj, $hj] = $argv;
$code = file($src); $out = '';
foreach ($code as $i => $l) {
    if (preg_match('/^\s*\/\*\* @psalm-trace (.*) \*\/$/', rtrim($l), $m)) {
        $vs = explode(', ', $m[1]);
        $l = 'obs(' . ($i + 1) . ', [' . implode(', ', array_map(fn($v) => "'$v' => $v", $vs)) . "]);\n";
    } elseif (preg_match('/^\s*(foreach|while|for) \(.*\{$|^\s*do \{$/', rtrim($l))) { $l = rtrim($l) . " tick();\n"; }
    if (str_contains($l, 'function src()')) { $l = "function src(): string { return 'T' . random_int(0, 9); }\n"; }
    if (!str_starts_with($l, 'function')) { $l = preg_replace('/echo ([^;]+);/', 'sink(' . ($i + 1) . ', $1);', $l); }
    $out .= $l;
}
$reached = [];
function sink(int $line, mixed $v): void { global $reached; if (is_string($v) && str_contains($v, 'T')) { $reached[$line] = true; } }
class Stop extends Error {}
$ticks = 0; $seen = []; $n_obs = 0;
function tick(): void { global $ticks; if (++$ticks > 400) { throw new Stop; } }
function obs(int $line, array $vars): void {
    global $seen; 
    foreach ($vars as $v => $x) {
        $k = match (true) { $x === null => 'null', is_bool($x) => $x ? 'true' : 'false', is_int($x) => "i$x", is_string($x) => "s$x", is_array($x) => $x ? 'A' : 'E', default => 'other' };
        if (count($seen[$line][$v] ?? []) < 60) { $seen[$line][$v][$k] = true; }
    }
}
eval('?>' . $out);
preg_match_all('/^function (f\d+)\(/m', $out, $m);
ob_start(fn() => '', 4096);
$t0 = microtime(true);
foreach ($m[1] as $f) { for ($r = 0; $r < 400; $r++) {
    $ticks = 0; $l = []; for ($j = mt_rand(0, 3); $j > 0; $j--) { $l[] = [0, 1, 5, '', 's', 'q'][mt_rand(0, 5)]; }
    try { $f($l); } catch (Throwable $e) {}
} }
ob_end_clean();
function split(string $t): array { $o = []; $c = ''; $d = 0; $q = false; for ($i = 0, $n = strlen($t); $i < $n; $i++) { $ch = $t[$i]; if ($ch === "'") { $q = !$q; } if (!$q) { if (str_contains('<{(', $ch)) { $d++; } if (str_contains('>})', $ch)) { $d--; } if ($ch === '|' && $d === 0) { $o[] = $c; $c = ''; continue; } } $c .= $ch; } $o[] = $c; return $o; }
// whether a shape has a key that is always there
function required(string $t): bool { $d = 0; $q = false; $item = ''; $items = []; for ($i = 0, $n = strlen($t); $i < $n; $i++) { $ch = $t[$i]; if ($ch === "'") { $q = !$q; } if (!$q) { if (str_contains('<{(', $ch)) { $d++; } if (str_contains('>})', $ch)) { $d--; } if ($ch === ',' && $d === 0) { $items[] = trim($item); $item = ''; continue; } } $item .= $ch; } $items[] = trim($item);
    foreach ($items as $x) { if (!str_starts_with($x, '...') && !preg_match("/^('[^']*'|[^:<{]+)\?:/", $x)) { return true; } } return false; }
function fits(string $k, array $atoms): bool {
    foreach ($atoms as $a) {
        if (str_contains($a, 'mixed') || $a === 'scalar' && !in_array($k, ['null', 'A', 'E'], true) || $a === 'array-key' && ($k[0] === 'i' || $k[0] === 's')) { return true; }
        if ($k === $a || ($a === 'bool' && ($k === 'true' || $k === 'false'))) { return true; }
        if ($k === 'A' && preg_match('/^(non-empty-)?(array|list)/', $a) && !str_starts_with($a, 'array<never') && $a !== 'array{}') { return true; }
        if ($k === 'E' && preg_match('/^(array|list)/', $a) && (!str_contains($a, '{') || $a === 'array{}' || !preg_match('/[{ ][^?{}:<,]+: /', $a) && !str_starts_with($a, 'list{'))) { return true; }
        if ($k === 'E' && preg_match('/^list\{[^,]*\?/', $a)) { return true; }
        if ($k === 'E' && preg_match('/^(array|list)\{(.*)\}$/', $a, $m) && !required($m[2])) { return true; }
        if ($k === 'E' && preg_match('/^(array|list)</', $a)) { return true; }
        if ($k[0] === 'i' && $k !== 'i') { $v = (int) substr($k, 1);
            if ($a === 'int' || $a === (string) $v) { return true; }
            if (preg_match('/^int<(min|-?\d+), (max|-?\d+)>$/', $a, $m) && ($m[1] === 'min' || $v >= (int) $m[1]) && ($m[2] === 'max' || $v <= (int) $m[2])) { return true; } }
        if ($k[0] === 's') { $v = substr($k, 1);
            if ($a === "'$v'" || $a === 'string' || (str_contains($a, 'string') && $a[0] !== "'" && ($v !== '' || str_starts_with($a, 'literal-str') || str_starts_with($a, 'lowercase')))) { return true; } }
    }
    return false;
}
$bad = [];
foreach (['base' => $bj, 'head' => $hj] as $w => $j) {
    $bad[$w] = []; $n = 0;
    foreach (json_decode(file_get_contents($j), true) ?? exit("no report $w\n") as $i) {
        if ($i['type'] !== 'Trace' || !preg_match('/^(\$\w+): (.*)$/s', $i['message'], $m)) { continue; }
        // the docblock is on the line before the statement it is on
        foreach ([$i['line_from'], $i['line_from'] - 1] as $line) { if (isset($seen[$line][$m[1]])) { $n++; $atoms = split($m[2]);
            foreach ($seen[$line][$m[1]] as $k => $_) { if (!fits((string) $k, $atoms)) { $bad[$w]["$line $m[1]"] = "$m[1] line $line holds $k, not in " . substr($m[2], 0, 160); } } break; } }
    }
    $said = []; foreach (json_decode(file_get_contents($j), true) as $i) { if ($i['type'] === 'TaintedHtml') { $said[$i['line_from']] = true; } }
    if ($said) { foreach (array_diff_key($reached, $said) as $line => $_) { $bad[$w]["taint $line"] = "MISSED TAINT line $line"; } echo "$w: ", count($reached), ' real taints, ', count($said), ' reported, ', count(array_diff_key($said, $reached)), " reported but never seen\n"; }
    echo "$w: $n traces checked, ", count($bad[$w]), " too narrow\n";
}
foreach (array_diff_key($bad['head'], $bad['base']) as $x) { echo "HEAD-ONLY $x\n"; }
foreach (array_diff_key($bad['base'], $bad['head']) as $x) { echo "BASE-ONLY $x\n"; }
printf("ran %d functions in %.1f s\n", count($m = array_filter(get_defined_functions()['user'], fn($f) => preg_match('/^f\d+$/', $f))), microtime(true) - $t0);

<?php
// php fuzz.php <seed> <functions> <out>: random functions around conditions, for base/head comparisons
mt_srand((int) $argv[1]);
$r = fn(int $n): int => mt_rand(0, $n - 1);
$pick = fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$vars = ['$a', '$b', '$c', '$n', '$o', '$l', '$g'];
$depth_of_closure = 0;
$leaf = function () use ($r, $pick, $vars, &$cond, &$depth_of_closure): string {
    $v = $pick($vars); $w = $pick($vars);
    switch ($r(60)) {
        case 0: return "$v === null"; case 1: return "$v !== null"; case 2: return $v; case 3: return "is_string($v)";
        case 4: return "is_int($v)"; case 5: return "isset($v)"; case 6: return "isset(\$l['k'])"; case 7: return "empty($v)";
        case 8: return "($v = src())"; case 9: return "($v = src()) !== null"; case 10: return "($v = strOrNull())"; case 11: return "($v = 5) > \$n";
        case 12: return "byRef($v)"; case 13: return "byRef(\$l['k'])"; case 14: return "preg_match('/(a)/', (string) \$n, \$m$w[1])";
        case 15: return "\$o->p !== null"; case 16: return "\$o instanceof Kid"; case 17: return "\$o->change()"; case 18: return "\$o->get() !== null";
        case 19: return "\$this->q !== null"; case 20: return "\$this->q = strOrNull()"; case 21: return "\$this->reset()";
        case 22: return "class_exists('Missing" . $r(3) . "')"; case 23: return "function_exists('missing" . $r(3) . "')"; case 24: return "defined('MISSING" . $r(3) . "')";
        case 25: return "$v === 's'"; case 26: return "$v !== 's'"; case 27: return "in_array($v, ['s', 't'], true)"; case 28: return "stop()"; case 29: return "assertStr($v)";
        case 30: return "(\$l['k'] = src())"; case 31: return "(\$l[] = $w)"; case 32: return "\$n++ > 2"; case 33: return "(\$new$w[1] = src()) !== null";
        case 34: return "strlen((string) $v) > 0"; case 35: return "\$_GET['x']"; case 36: return "($v = \$_GET['y'])"; case 37: return "$v === $w"; case 38: return "\$l !== []";
        case 39: return "method_exists(\$o, 'gone')"; case 40: return "is_callable($v)"; case 41: return "file_exists('/missing" . $r(2) . ".php')";
        case 42: return "ctype_digit((string) \$g)"; case 43: return "(bool) $v"; case 44: return "count(\$l) > 1"; case 45: return "\$undef$w[1]";
        case 46: return "++\$i"; case 47: return "--\$i"; case 48: return "\$i-- > 1"; case 49: return "(\$i += 2)"; case 50: return "(\$l[++\$i] ?? null)";
        case 51: return "(\$b .= 'x')"; case 52: return "!++\$i"; case 53: return "(\$o->p = strOrNull())"; case 54: return "(\$b ??= src())";
        case 55: return "([\$a, \$b] = [strOrNull(), src()])"; case 56: return "\$o->get()"; case 57: return "strlen(\$this->q ?? '')"; case 58: return "(\$v2 = src())"; case 59: return "++\$n";
    }
    throw new LogicException;
};
$cond = function (int $d) use (&$cond, $leaf, $r, $pick, $vars, &$depth_of_closure): string {
    if ($d <= 0) { return $leaf(); }
    $k = $r(48);
    $a = fn() => $cond($d - 1 - $r(2));
    switch (true) {
        case $k < 11: return '(' . $a() . ' || ' . $a() . ')';
        case $k < 22: return '(' . $a() . ' && ' . $a() . ')';
        case $k < 25: return '!' . '(' . $a() . ')';
        case $k === 25: return '(' . $a() . ' xor ' . $a() . ')';
        case $k === 26: return '(' . $a() . ' or ' . $a() . ')';
        case $k === 27: return '(' . $a() . ' and ' . $a() . ')';
        case $k === 28: return '(' . $pick($vars) . ' ?? ' . $a() . ')';
        case $k === 29: return '(' . $a() . ' ? ' . $a() . ' : ' . $a() . ')';
        case $k === 30: return 'match (true) { ' . $a() . ' => ' . $a() . ', default => ' . $a() . ' }';
        case $k === 31: return '(' . $a() . ') === ' . $pick(['true', 'false']);
        case $k === 32: return $pick(['true', 'false']) . ' == (' . $a() . ')';
        case $k === 33: return '(' . $a() . ' ?: ' . $a() . ')';
        case $k === 34: return '(function () use (' . $pick(['$a', '&$a']) . ', $n, $o, $l): bool { return (bool) ($a || $n) && $o->p; })()';
        case $k === 35: return 'array_filter($l, fn(mixed $i): bool => $i !== null && ($a || $i))';
        case $k === 36: return '(new class { public ?string $z = null; public function t(): bool { return $this->z !== null && $this->z !== "" || rand(0, 1); } })->t()';
        case $k === 37: return '(' . $a() . ' || ' . $pick(['exit()', 'throw new Exception()']) . ')';
        case $k >= 40:
            $x = '((' . $a() . ' && ' . $leaf() . ') || ' . $leaf() . ')'; if ($r(4) === 0) { $x = '((' . $a() . ' || ' . $leaf() . ') && ' . $leaf() . ')'; }
            $x = [fn() => "!$x", fn() => "!($x === true)", fn() => "($x === true)", fn() => "!!$x", fn() => "(true == !$x)", fn() => "!(!$x || " . $leaf() . ')', fn() => "!(!$x && " . $leaf() . ')', fn() => "!$x"][$r(8)]();
            return '(' . $x . $pick([' || ', ' || ', ' && ']) . $a() . ')';
        default: // chains
            $n = 3 + $r(4); $op = $pick([' || ', ' && ']); $p = [];
            for ($i = 0; $i < $n; $i++) { $p[] = $r(4) === 0 ? $cond($d - 1) : $leaf(); }
            return '(' . implode($op, $p) . ')';
    }
};
$trace = fn(string $in): string => "$in/** @psalm-trace \$a, \$b, \$c, \$n, \$o, \$l, \$g */\n$in;\n";
$use = fn(string $in): string => $in . $pick(['echo (string) $a;', 'echo (string) $g;', 'echo $m1 ?? "";', '$x = new Missing1();', 'missing1();', 'echo MISSING1;', 'takeStr($b);', 'takeStr($this->q);', 'takeStr($o->p);', '$o->kid();', 'echo $newa;', '$a = null;', '$b = src();', 'echo (string) $l["k"];', 'if ($a) { echo 1; }', '$o->gone();', 'require "/missing1.php";', '$w = $c; echo (string) $w;']) . "\n";
$body = fn(string $in): string => $trace($in) . $use($in) . $use($in);
$stmt = function (int $d, string $in) use (&$stmt, $cond, $body, $r, $pick): string {
    $c = fn() => $cond(1 + $r(3)); $i2 = $in . '    '; $b = fn() => $body($i2) . ($d > 0 && $r(4) === 0 ? $stmt($d - 1, $i2) : '');
    $leave = fn() => $r(3) === 0 ? $i2 . $pick(['return;', 'throw new Exception();', 'exit;']) . "\n" : '';
    return match ($r(12)) {
        0, 1 => "{$in}if (" . $c() . ") {\n" . $b() . $leave() . "$in}\n",
        2, 3 => "{$in}if (" . $c() . ") {\n" . $b() . $leave() . "$in} else {\n" . $b() . "$in}\n",
        4, 5 => "{$in}if (" . $c() . ") {\n" . $b() . $leave() . "$in} elseif (" . $c() . ") {\n" . $b() . "$in} else {\n" . $b() . "$in}\n",
        6 => "{$in}while (" . $c() . ") {\n" . $b() . "$in}\n",
        7 => "{$in}foreach (\$l as \$it) {\n{$i2}if (" . $c() . ") {\n" . $b() . $i2 . $pick(['continue;', 'break;', '$n++;']) . "\n$i2}\n$in}\n",
        8 => "{$in}\$t = " . $c() . " ? \$a : \$b;\n",
        9 => "{$in}" . $pick(['', '$t = ']) . $c() . ";\n",
        10 => "{$in}do {\n" . $b() . "$in} while (" . $c() . ");\n",
        11 => "{$in}try {\n{$i2}if (" . $c() . ") {\n" . $b() . "$i2}\n$in} catch (Exception \$e) {\n" . $b() . "$in} finally {\n{$i2}echo 1;\n$in}\n",
    } . $body($in);
};
$o = <<<'P'
<?php
class Base2 { public ?string $p = null; public function change(): bool { $this->p = null; return (bool) rand(0, 1); } /** @psalm-mutation-free */ public function get(): ?string { return $this->p; } }
final class Kid extends Base2 { public function kid(): void {} }
/** @return int|string|null */ function src() { return [1, 's', null][rand(0, 2)]; }
function strOrNull(): ?string { return rand(0, 1) ? 's' : null; }
/** @param-out int|string $x */ function byRef(mixed &$x): bool { $x = rand(0, 1) ? 1 : 's'; return (bool) rand(0, 1); }
/** @psalm-assert-if-true string $x */ function assertStr(mixed $x): bool { return is_string($x); }
function takeStr(string $s): void { echo $s; }
function stop(): never { exit; }

P;
for ($f = 0; $f < (int) $argv[2]; $f++) {
    $o .= "final class C$f { private ?string \$q = null; public function reset(): bool { \$this->q = null; return (bool) rand(0, 1); }\n/** @param array{k?: string|null, 0?: int}|list<string> \$l @param 's'|'t'|null \$c */\npublic function f(?string \$a, int|string|null \$b, ?string \$c, int \$n, Base2 \$o, array \$l): void {\n    \$g = \$_GET['g'];\n" . $stmt(2, '    ') . ($r(2) ? $stmt(1, '    ') : '') . "}}\n";
}
file_put_contents($argv[3], $o);

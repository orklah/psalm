<?php
// php neg.php <seed> <functions> <out>: conditions whose first operand is mostly a negated or compared one
mt_srand((int) $argv[1]);
$pick = fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$leaf = fn() => str_replace('$v', $pick(['$a', '$b', '$c']), $pick(['$v !== null', '$v === null', 'is_string($v)', '$v', 'r()', 'r()', '($v = s())', '($v = s()) !== null', "isset(\$v)", '$d', "\$v === 'x'", 'byRef($v)', '$o->p !== null', '$o->reset()', '($v || exit())', '$n++ > 2', '++$n', "\$v = \$_GET['x']"]));
$cond = function (int $d, bool $first) use (&$cond, $leaf, $pick): string {
    if ($d <= 0) { return '(' . $leaf() . ')'; }
    $k = mt_rand(0, $first ? 9 : 14);
    $l = $cond($d - 1, $first); $r = $cond($d - 1 - mt_rand(0, 2), false);
    return match (true) {
        $k < 3 => "($l || $r)", $k < 5 => "($l && $r)", $k < 7 => "!($l || $r)", $k === 7 => "!($l && $r)",
        $k === 8 => $pick(["(($l || $r) === true)", "(true == ($l && $r))", "(($l && $r) === false)", "(($l || $r) !== true)"]), $k === 9 => $pick(["!!($l && $r)", "!!($l || $r)", "!$l"]),
        default => '(' . $leaf() . ')',
    };
};
$t = '/** @psalm-trace $a, $b, $c, $n, $o */;';
$use = fn() => $pick(['t($a);', 't($b);', 't($c);', 't($o->p);', 'echo (string) $a;', 'if ($b) { echo 1; }']);
$o = <<<'P'
<?php
function r(): bool { return (bool) rand(0, 1); } function t(string $s): void { echo $s; } function s(): ?string { return rand(0, 1) ? 's' : null; }
/** @param-out int|string $x */ function byRef(mixed &$x): bool { $x = rand(0, 1) ? 1 : 's'; return r(); }
final class O { public ?string $p = null; public function reset(): bool { $this->p = null; return r(); } }

P;
for ($f = 0; $f < (int) $argv[2]; $f++) {
    $n1 = $pick(['$a', '$b', '$c']); $n2 = $pick(['r()', '$d', $leaf()]); $w = $pick(['!(%s)', '!(%s)', '(!(%s) === true)', '((%s) === true)', '(true == !(%s))']);
    $c = mt_rand(0, 1) ? $cond(mt_rand(2, 4), true) : sprintf($w, "($n1 " . $pick(['!== null', '=== null']) . " && $n2) || " . $leaf()) . ' || ' . $cond(mt_rand(0, 2), false);
    $e = mt_rand(0, 2) ? $cond(mt_rand(1, 3), true) : null; $leave = $pick(['', '', 'return;', 'exit;', 'throw new Exception();']);
    $s = match (mt_rand(0, 5)) {
        0, 1, 2 => "if ($c) {\n$t\n{$use()}\n$leave }" . ($e !== null ? " elseif ($e) {\n$t\n{$use()} }" : '') . " else {\n$t\n{$use()} }",
        3 => "if ($c) {\n$t\n{$use()}\n$leave }", 4 => "while ($c) {\n$t\n{$use()} }", 5 => "echo $c ? \$a : \$b;",
    };
    $o .= "final class C$f { public function f(?string \$a, ?string \$b, ?string \$c, bool \$d, int \$n, O \$o): void {\n$s\n$t\n{$use()}\n{$use()} } }\n";
}
file_put_contents($argv[3], $o);

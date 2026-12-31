<?php
// php fuzz.php <seed> <functions> <out> [items]: random functions with nested loops, for base/head comparisons
mt_srand((int) $argv[1]);
$r = fn(int $n) => mt_rand(0, $n - 1);
$pick = fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$vars = ['$a', '$b', '$c', '$d', '$x', '$y'];
$value = function () use ($r, $pick, $vars): string {
    return match ($r(16)) {
        0, 1 => 'null', 2 => 'true', 3 => 'false', 4 => (string) $r(4), 5 => $pick(['""', '"s"', '"t"']),
        6, 7, 8 => $pick($vars), 9 => 'src()', 10 => '[]', 11 => '[' . $pick($vars) . ']', 12 => 'mix()',
        13 => '(string) ' . 'strlen("ab")', 14 => 'rand(0, 1) === 1', 15 => 'rand(0, 9)',
    };
};
$cond = function () use ($r, $pick, $vars): string {
    $v = $pick($vars);
    return match ($r(10)) {
        0 => "$v === null", 1 => "$v !== null", 2 => "$v", 3 => "!$v", 4 => "is_string($v)", 5 => "is_int($v)",
        6 => "isset($v)", 7 => 'rand(0, 1) === 1', 8 => "$v === " . $pick(['0', '"s"', 'true']), 9 => "is_array($v) && rand(0, 1) === 1",
    };
};
$stmts = function (int $depth, int $loops, int $n, string $in) use (&$stmts, $r, $pick, $vars, $value, $cond): string {
    static $u = 0;
    $o = '';
    for ($i = 0; $i < $n; $i++) {
        $v = $pick($vars);
        $k = $r(30);
        if ($loops < 3 && $k < 9 - 2 * $loops) {
            $u++;
            $body = $stmts($depth + 1, $loops + 1, 2 + $r(4), $in . '    ');
            if ($r(2)) { $body = $in . '    ' . $pick($vars) . ' = ' . $pick(['null', '0', 'false', '""', '[]']) . ";\n" . $body; }
            $o .= match ($r(8)) {
                0, 1, 2 => "{$in}foreach (\$l as \$k$u) {\n$body$in}\n",
                3 => "{$in}foreach (\$l as $v) {\n$body$in}\n",
                4 => "{$in}while (" . $cond() . ") {\n$body$in    if (rand(0, 5) === 1) { break; }\n$in}\n",
                5 => "{$in}for (\$i$u = 0; \$i$u < 4; \$i$u++) {\n$body$in}\n",
                6 => "{$in}do {\n$body$in} while (" . $cond() . ");\n",
                7 => "{$in}while (rand(0, 3) !== 1) {\n$body$in}\n",
            };
            continue;
        }
        if (isset($GLOBALS['argv'][4]) && $r(4) === 0) {
            $u++;
            $o .= $in . match ($r(9)) {
                0 => "\$q = ['id' => " . $value() . "];\n",
                1 => "\$q['id'] = " . $value() . ";\n",
                2 => "$v = \$q['id'];\n",
                3 => "if (\$q['id'] !== null) {\n$in    $v = \$q['id'];\n$in}\n",
                4 => "\$w->p = " . $value() . ";\n",
                5 => "\$w = made(" . $value() . ");\n",
                6 => "$v = \$w->p;\n",
                7, 8 => "try {\n$in    try {\n$in        $v = " . $value() . ";\n$in        thrower();\n$in        $v = " . $value() . ";\n$in    } finally {\n$in        foreach (\$l as \$k$u) {\n"
                    . $stmts($depth + 2, 3, 2 + $r(3), $in . '            ') . "$in        }\n$in    }\n$in} catch (Exception \$e) {\n$in    \$n++;\n$in}\n",
            };
            continue;
        }
        $o .= $in . match (true) {
            $k < 15 => "$v = " . $value() . ";\n",
            $k < 17 && $depth < 5 => 'if (' . $cond() . ") {\n" . $stmts($depth + 1, $loops, 1 + $r(3), $in . '    ') . "$in} else {\n" . $stmts($depth + 1, $loops, 1 + $r(2), $in . '    ') . "$in}\n",
            $k < 20 && $depth < 5 => 'if (' . $cond() . ") {\n" . $stmts($depth + 1, $loops, 1 + $r(2), $in . '    ') . ($loops && $r(3) === 0 ? "$in    " . $pick(['continue', 'continue', 'break', 'return']) . ";\n" : '') . "$in}\n",
            $k < 23 => $pick(["echo is_string($v) ? $v : 1;\n", "if (is_string($v)) { echo $v; }\n", "take($v);\n"]),
            $k === 23 => "\$s .= is_string($v) ? $v : 'z';\n",
            $k === 24 => "\$n++;\n",
            $k === 25 => "\$m[] = $v;\n",
            $k === 26 => "\$m['k'] = " . $value() . ";\n",
            $k === 27 => $pick(["unset($v); $v = null;\n", "$v ??= " . $value() . ";\n"]),
            $k === 28 => $pick(["try { $v = thrower(); } catch (Exception \$e) { " . $pick($vars) . " = \$e->getMessage(); }\n", "\$f = function () use (&$v): void { $v = src(); }; \$f();\n"]),
            default => $pick(["\$ref = &$v; \$ref = " . $value() . ";\n", "echo \$s;\n", "if (\$n > 2) { \$n = 0; }\n"]),
        };
    }
    return $o;
};
$o = "<?php\n/** @psalm-taint-source input */\nfunction src(): string { return (string) random_int(0, 9); }\nfunction mix(): mixed { return rand(0, 1) ? 1 : 'm'; }\nfunction take(mixed \$v): void { var_export(\$v); }\nfunction thrower(): int { if (rand(0, 1)) { throw new Exception('e'); } return 1; }\n";
if (isset($argv[4])) { $o .= "final class W { public null|bool|int|string|array \$p = null; }\nfunction made(null|bool|int|string|array \$p): W { \$w = new W; \$w->p = \$p; return \$w; }\n"; }
for ($f = 0; $f < (int) $argv[2]; $f++) {
    $o .= "/** @param list<int|string> \$l */\nfunction f$f(array \$l): void {\n";
    foreach ($vars as $v) { $o .= "    $v = " . $pick(['null', '0', '"i"', 'false', '[]', 'src()', 'rand(0, 1) ? 1 : null']) . ";\n"; }
    $o .= "    \$s = ''; \$n = 0; \$m = [];" . (isset($argv[4]) ? " \$q = ['id' => null]; \$w = new W; \$w->p = null;" : '') . "\n    foreach (\$l as \$k0) {\n" . $stmts(1, 1, 3 + $r(4), '        ') . "        /** @psalm-trace \$a, \$b, \$c, \$d, \$x, \$y, \$s, \$n, \$m */\n        take(\$k0);\n    }\n";
    $o .= "    /** @psalm-trace \$a, \$b, \$c, \$d, \$x, \$y, \$s, \$n, \$m */\n    take([\$a, \$b, \$c, \$d, \$x, \$y, \$s, \$n, \$m]);\n}\n";
}
file_put_contents($argv[3], $o);

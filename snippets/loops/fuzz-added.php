<?php
// php fuzz-added.php <seed> <functions> <out>: random loops over what they only add to, traced once they are left
mt_srand((int) $argv[1]);
$r = fn(int $n) => mt_rand(0, $n - 1);
$pick = fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$key = fn(): string => $pick(["'$'", '$k', '$k', 'rand(0, 2)', "'u'", "'v'"]);
$add = function () use ($r, $pick, $key): string {
    $k = str_replace("'$'", "'w'", $key());
    return match ($r(24)) {
        0 => '$n++;', 1 => '$n--;', 2 => '$n += 2;', 3 => '$n -= 3;', 4 => '$n = ' . $r(6) . ';',
        5 => '$s .= "b";', 6 => '$s .= $k;', 7 => '$s = "r";',
        8 => '$g |= ' . $pick(['1', '2', '4']) . ';', 9 => '$g ^= ' . $pick(['1', '4']) . ';', 10 => '$g = $g | 8;',
        11 => '$m[] = ' . $pick(['1', '$k', '"x"', 'null', '$n', '$s']) . ';', 12 => "\$m[$k] = " . $pick(['1', '$k', 'null']) . ';',
        13, 14 => "\$q[$k] = ['t' => " . $pick(['$k', '1', '"x"']) . ", 'c' => " . $pick(['false', 'true', '0', 'null']) . '];',
        15, 16 => "\$q[$k]['c'] = " . $pick(['true', 'true', '1', 'false', '$k']) . ';', 17 => "\$q[$k]['t'] = " . $pick(['null', '$n', '"y"']) . ';',
        18 => "\$q[$k]['d'][] = " . $pick(['1', '"z"']) . ';', 19 => "\$q[] = ['c' => " . $pick(['1', 'true']) . '];', 20 => "unset(\$q[$k]);",
        21 => '$p = ' . $pick(['$k', 'null', '$n']) . ';', 22 => 'if ($p !== null) { $q[$p][\'c\'] = true; }', 23 => '$m = [];',
    };
};
$stmts = function (int $loops, int $n, string $in) use (&$stmts, $r, $pick, $add): string {
    static $u = 0;
    $o = '';
    for ($i = 0; $i < $n; $i++) {
        $k = $r(20);
        if ($loops < 3 && $k < 6 - 2 * $loops) {
            $u++;
            $body = $stmts($loops + 1, 1 + $r(4), $in . '    ');
            $end = "$in    if (rand(0, 4) === 1) { " . $pick(['break', 'break', 'return']) . "; }\n";
            $o .= match ($r(12)) {
                0, 1, 2 => "{$in}foreach (\$l as \$k) {\n$body$in}\n",
                3 => "{$in}while (rand(0, 3) !== 1) {\n$body$in}\n",
                4 => "{$in}while (\$n-- > 0) {\n$body$in}\n",
                5 => "{$in}while (\$n++ < 9) {\n$body$end$in}\n",
                6 => "{$in}do {\n$body$in} while (rand(0, 3) !== 1);\n",
                7 => "{$in}\$z = " . ($r(5) + 1) . ";\n{$in}do {\n$body$in} while (--\$z);\n",
                8 => "{$in}do {\n$body$end$in} while (\$n++ < 7);\n",
                9 => "{$in}do {\n$body$end$in} while ((\$n -= 2) > 0);\n",
                10 => "{$in}for (\$z = 0; \$z < 4; \$z++) {\n$body$in}\n",
                11 => "{$in}for (\$z = 6; \$z; --\$z) {\n$body$in}\n",
            };
        } elseif ($k < 11 && strlen($in) < 20) {
            $o .= "{$in}if (rand(0, 1) === 1) {\n" . $stmts($loops, 1 + $r(2), $in . '    ') . ($loops && $r(4) === 0 ? "$in    " . $pick(['continue', 'continue', 'break', 'return', 'throw new Exception', $loops > 1 ? 'break 2' : 'break', $loops > 1 ? 'continue 2' : 'break']) . ";\n" : '') . "$in}" . ($r(2) ? " else {\n" . $stmts($loops, 1 + $r(2), $in . '    ') . "$in}" : '') . "\n";
        } else {
            $o .= $in . $add() . "\n";
        }
    }
    return $o;
};
$o = "<?php\n";
for ($f = 0; $f < (int) $argv[2]; $f++) {
    $o .= "/** @param list<int|string> \$l */\nfunction f$f(array \$l): void {\n    \$k = 'k'; \$z = 0; \$p = null; \$n = " . $r(4) . "; \$s = " . $pick(['""', '"a"', '"0"']) . "; \$g = " . $pick(['0', '1']) . "; \$m = []; \$q = [];\n";
    for ($i = 1 + $r(2); $i > 0; $i--) {
        $body = $stmts(1, 2 + $r(4), '        ');
        $try = $r(3) === 0;
        $o .= $try ? "    try {\n" : '';
        $o .= match ($r(6)) {
            0, 1, 2 => "    foreach (\$l as \$k) {\n$body    }\n", 3 => "    do {\n$body    } while (rand(0, 2) !== 1);\n",
            4 => "    \$z = 3;\n    do {\n$body        if (rand(0, 6) === 1) { break; }\n    } while (--\$z);\n", 5 => "    while (rand(0, 2) !== 1) {\n$body    }\n",
        };
        $trace = "    /** @psalm-trace \$n, \$s, \$g, \$m, \$q, \$p */\n    rand(0, 1);\n";
        $o .= $try ? "    \$n = 0; \$s = ''; \$g = 0; \$m = []; \$q = [];\n    } catch (Exception \$e) {\n$trace    } finally {\n$trace    }\n" : '';
        $o .= $trace;
    }
    $o .= "    foreach (\$q as \$i) {\n        \$t = \$i['t'] ?? 'none';\n        \$c = \$i['c'] ?? 'none';\n        \$d = \$i['d'] ?? 'none';\n        /** @psalm-trace \$t, \$c, \$d */\n        rand(0, 1);\n"
        . "        if (\$c === true) {\n            \$e = \$i['t'] ?? 'none';\n            /** @psalm-trace \$e, \$d */\n            rand(0, 1);\n        }\n    }\n"
        . "    foreach (\$m as \$i) {\n        /** @psalm-trace \$i */\n        rand(0, 1);\n    }\n}\n";
}
file_put_contents($argv[3], $o);

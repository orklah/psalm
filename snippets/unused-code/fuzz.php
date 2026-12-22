<?php
// Random hierarchies in one project, for comparing the graph and the issues of two Psalm versions:
// php fuzz.php <dir> <hierarchies> <seed>
// Each namespace holds interfaces, traits (aliases, visibilities, insteadof), classes (some abstract, some of lib/, which
// is outside of the project), redefinitions, magic methods, class aliases and a file using some of it.
[, $dir, $count, $seed] = $argv;
foreach (['src', 'lib'] as $d) { @mkdir("$dir/$d", 0777, true); }
mt_srand((int) $seed);
$pick = static fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$chance = static fn(int $percent): bool => mt_rand(1, 100) <= $percent;
$names = ['a', 'b', 'c', 'd', 'e', 'camelCase', '__toString', '__destruct', '__clone', '__invoke'];
$method = static function (string $name, string $visibility, string $body): string {
    $return = match ($name) { '__toString' => ': string', '__destruct', '__clone' => '', default => ': int' };
    $body = match ($name) { '__toString' => "return '';", '__destruct', '__clone' => '', default => $body };
    return "    $visibility function $name()$return { $body }\n";
};
for ($n = 0; $n < $count; $n++) {
    $src = $lib = '';
    $add = static function (string $code, bool $external) use (&$src, &$lib): void { $external ? $lib .= $code : $src .= $code; };
    $interfaces = $traits = $classes = [];
    for ($i = 0; $i < 4; $i++) {
        $external = $i === 0 && $chance(50);
        $parents = $i > 0 && !$external && $chance(40) ? ' extends I' . mt_rand(0, $i - 1) : '';
        $body = '';
        foreach (array_rand(array_flip(array_slice($names, 0, 7)), mt_rand(2, 3)) as $name) {
            $body .= '    public function ' . $name . '()' . ($name === '__toString' ? ': string' : ': int') . ";\n";
        }
        $add("interface I$i$parents\n{\n$body}\n", $external);
        $interfaces[] = "I$i";
    }
    for ($i = 0; $i < 3; $i++) {
        $body = $i > 0 && $chance(30) ? '    use T' . ($i - 1) . ";\n" : '';
        foreach (array_rand(array_flip($names), mt_rand(2, 4)) as $name) {
            if ($chance(15) && $name[0] !== '_') {
                $body .= "    abstract public function $name(): int;\n";
                continue;
            }
            $visibility = $name[0] === '_' ? 'public' : $pick(['public', 'public', 'protected', 'private']);
            $body .= $method($name, $visibility, 'return ' . ($chance(40) ? '$this->' . $pick(['a', 'b', 'c']) . '()' : '1') . ';');
        }
        $add("trait T$i\n{\n$body}\n", false);
        $traits[] = "T$i";
    }
    for ($i = 0; $i < 9; $i++) {
        $external = $i < 2 && $chance(40);
        $parent = $i > 0 && $chance(85) ? ' extends C' . ($external ? 0 : mt_rand(max(0, $i - 4), $i - 1)) : '';
        if ($external && $i === 1 && !str_contains($lib, 'class C0')) { $parent = ''; }
        $implements = $chance(45) ? ' implements ' . $pick($external ? ['I0'] : $interfaces) : '';
        if ($external && !str_contains($lib, 'interface I0')) { $implements = ''; }
        $body = '';
        if (!$external && $chance(35)) {
            $trait = $pick($traits);
            $adapt = '';
            if ($chance(40)) { $adapt .= "        $trait::" . $pick(['a', 'b', 'c', 'd', 'e']) . ' as ' . $pick(['', 'public ', 'protected ', 'private ']) . $pick(['alias1', 'alias2', 'a', 'camelcase']) . ";\n"; }
            if ($chance(25)) { $adapt .= "        $trait::" . $pick(['a', 'b', 'c', 'd', 'e']) . ' as ' . $pick(['public', 'protected', 'private']) . ";\n"; }
            if ($chance(35)) {
                $other = $pick(array_values(array_diff($traits, [$trait])));
                foreach (['a', 'b', 'c', 'd', 'e', 'camelCase', '__toString'] as $name) {
                    if ($chance(50)) { $adapt .= "        $trait::$name insteadof $other;\n"; }
                }
                $trait .= ", $other";
            }
            $body .= "    use $trait" . ($adapt === '' ? ";\n" : " {\n$adapt    }\n");
        }
        foreach (array_rand(array_flip($names), mt_rand(2, 4)) as $name) {
            if ($i > 1 && $chance(35)) { continue; }
            $visibility = $name[0] === '_' ? 'public' : $pick(['public', 'public', 'public', 'protected', 'private']);
            $call = $pick($parent === '' ? ['$this->', 'self::'] : ['$this->', '$this->', 'self::', 'parent::']) . $pick(['a', 'b', 'c', 'd', 'e', 'alias1', 'camelCase']) . '()';
            $body .= $method($name, $visibility, 'return ' . ($chance(50) ? $call : '1') . ';');
        }
        if ($chance(20)) { $body .= "    public function dyn(string \$n): mixed { return \$this->{\$n}(); }\n"; }
        if ($chance(10)) { $body .= "    /** @psalm-api */\n    public function api(): int { return 1; }\n"; }
        $add(($chance(12) ? "/** @psalm-api */\n" : '') . ($chance(20) ? 'abstract ' : '') . "class C$i$parent$implements\n{\n$body}\n", $external);
    }
    if ($chance(30)) {
        $src .= "class_alias(C1::class, 'N$n\\\\CA');\nclass CB extends CA implements I2\n{\n    public function a(): int { return 1; }\n}\n";
    }
    if ($chance(40)) {
        $src .= "enum E implements I1\n{\n    case A;\n    use T0;\n    public function b(): int { return 1; }\n}\n";
    }
    $src .= "function run" . "(I1 \$i, C2 \$c): void\n{\n    \$i->a();\n    echo \$c->b();\n";
    for ($i = 0; $i < 6; $i++) {
        $src .= '    ' . ($chance(50) ? 'echo ' : '') . '(new C' . mt_rand(0, 8) . '())->' . $pick(['a', 'b', 'c', 'd', 'e', 'alias1', 'camelCase']) . "();\n";
    }
    if ($chance(40)) { $src .= '    $m = (string) getenv("M"); (new C' . mt_rand(0, 8) . '())->{$m}();' . "\n"; }
    for ($i = 0; $i < 3; $i++) {
        if ($chance(40)) { $src .= '    (new C' . mt_rand(0, 8) . "())->dyn('e');\n"; }
    }
    $src .= "}\n";
    file_put_contents("$dir/src/N$n.php", "<?php\nnamespace N$n;\n\n$src");
    file_put_contents("$dir/lib/N$n.php", "<?php\nnamespace N$n;\n\n$lib");
}
file_put_contents("$dir/psalm.xml", '<?xml version="1.0"?>
<psalm errorLevel="4" xmlns="https://getpsalm.org/schema/config" findUnusedCode="true" runTaintAnalysis="false">
    <projectFiles><directory name="src"/></projectFiles>
    <extraFiles><directory name="lib"/></extraFiles>
</psalm>
');

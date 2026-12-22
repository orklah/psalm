<?php
// Synthetic project with a wide and deep class hierarchy.
// php gen.php <dir> <classes> <base methods> <own methods> <dynamic calls in the base class>
[, $dir, $classes, $base_methods, $own_methods, $dynamic] = $argv;
@mkdir("$dir/src", 0777, true);
mt_srand(1);
$write = static fn(string $name, string $code) => file_put_contents("$dir/src/$name.php", "<?php\nnamespace App;\n\n$code\n");
for ($i = 0; $i < 20; $i++) {
    $write("I$i", "interface I$i\n{\n    public function m" . ($i * 3) . "(): int;\n    public function own$i(): int;\n}");
}
$write('T', "trait T\n{\n    public function shared(): int { return 1; }\n    public function other(): int { return \$this->shared(); }\n}");
$body = '';
for ($i = 0; $i < $base_methods; $i++) {
    $body .= "    public function m$i(): int { return " . ($i > 0 ? '$this->m' . ($i - 1) . '()' : '1') . "; }\n";
}
$body .= "    public function __toString(): string { return ''; }\n    public function __destruct() {}\n";
for ($i = 0; $i < $dynamic; $i++) {
    $body .= "    public function call$i(string \$name): mixed { return \$this->{\$name}(); }\n";
}
$write('C0', "abstract class C0\n{\n$body}");
$main = '';
for ($c = 1; $c < $classes; $c++) {
    // 40 direct children, then a random parent: about 5 levels deep
    $parent = $c <= 40 ? 0 : mt_rand(1, max(1, intdiv($c, 4)));
    $body = $c % 10 === 0 ? "    use T;\n" : '';
    $implements = [];
    foreach (array_unique([mt_rand(0, 19), mt_rand(0, 19)]) as $i) {
        $implements[] = "I$i";
        $body .= "    public function own$i(): int { return $c; }\n";
    }
    for ($i = 0; $i < $own_methods; $i++) {
        $body .= "    public function c{$c}_$i(): int { return \$this->m" . mt_rand(0, $base_methods - 1) . "(); }\n";
    }
    foreach (array_unique([mt_rand(0, $base_methods - 1), mt_rand(0, $base_methods - 1), mt_rand(0, $base_methods - 1)]) as $i) {
        $body .= "    public function m$i(): int { return $c; }\n";
    }
    $write("C$c", "class C$c extends C$parent implements " . implode(', ', $implements) . "\n{\n$body}");
    if ($c % 2) {
        $main .= "echo (new C$c())->c{$c}_0();\n";
    }
}
$main .= "echo (new C1())->m" . ($base_methods - 1) . "();\n";
$write('main', $main);
file_put_contents("$dir/psalm.xml", '<?xml version="1.0"?>
<psalm errorLevel="4" xmlns="https://getpsalm.org/schema/config" findUnusedCode="true" runTaintAnalysis="false">
    <projectFiles><directory name="src"/></projectFiles>
</psalm>
');

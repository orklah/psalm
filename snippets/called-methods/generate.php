<?php
// Synthetic project: static methods in call chains of $length, ending in a write of a static property in 1 class of 10.
// A class only calls the next ones of its group of 10.
[, $dir, $classes, $length] = $argv;
$methods = 20;
@mkdir("$dir/src", 0777, true);
for ($i = 0; $i < $classes; $i++) {
    $code = "<?php\nfinal class C$i\n{\n    public static bool \$p = false;\n";
    for ($j = 0; $j < $methods; $j++) {
        $end = $j % $length === $length - 1;
        $body = $end ? ($i % 10 === 9 ? "        self::\$p = true;\n" : '') : "        self::m" . ($j + 1) . "();\n";
        for ($k = 1; $k <= 3; $k++) {
            $body .= '        C' . (min($classes - 1, intdiv($i, 10) * 10 + min(9, $i % 10 + $k))) . '::m' . ($methods - 1) . "();\n";
        }
        $code .= "    public static function m$j(): void\n    {\n$body    }\n";
    }
    file_put_contents("$dir/src/C$i.php", "$code}\n");
}
file_put_contents("$dir/psalm.xml", '<psalm errorLevel="8" runTaintAnalysis="false" findUnusedCode="false" autoloader="autoload.php"><projectFiles><directory name="src"/></projectFiles></psalm>');
file_put_contents("$dir/autoload.php", "<?php\nspl_autoload_register(static function (string \$c): void { if (is_file(__DIR__ . \"/src/\$c.php\")) { require __DIR__ . \"/src/\$c.php\"; } });\n");

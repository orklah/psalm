<?php // gen.php <shape> <n>: a generated file whose analysis should cost n
[, $shape, $n] = $argv; $n = (int) $n;
echo "<?php\n";
if ($shape === 'rows') { // a table of rows, as the fonts of TCPDF
    echo '$t = [';
    for ($i = 0; $i < $n; $i++) echo "$i => [", $i % 700, ', ', "-", 1 + $i % 611, ', ', $i % 997, ', ', $i % 803, "], ";
    echo "];\necho \$t[3][1];\n";
} elseif ($shape === 'inherited') { // a large file whose methods run on objects of classes inheriting it
    echo "class A {\n public string \$p = '';\n";
    for ($i = 0; $i < 60; $i++) echo " public function m$i(string \$x): string { \$this->p = \$x; return \$this->p; }\n";
    for ($i = 0; $i < $n; $i++) echo " public function f$i(array \$a): array { return [\$a['x'] ?? 1, \$a['y'] ?? 2, \$a['z'] ?? 3, 'a' . $i, 'b' . $i]; }\n";
    echo "}\nclass B extends A {}\n\$b = new B();\n";
    for ($i = 0; $i < 60; $i++) echo "echo \$b->m$i(\$_GET['$i']);\n";
} else { // statements at file scope, with as many variables
    for ($i = 0; $i < $n; $i++) echo "\$v$i = trim(\$_SERVER['k$i']);\n";
}

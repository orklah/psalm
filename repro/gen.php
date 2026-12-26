<?php
// php gen.php <shape> <items>: one generated file
[, $shape, $n] = $argv;
$n = (int) $n;
echo "<?php\n\n\$x = (string) getenv('X');\n\$a = [];\n\$s = '';\n";
$list = in_array($shape, ['list-concat', 'map-concat', 'map-shape', 'nested-config'], true);
if ($list) echo "\$a = [\n";
for ($i = 0; $i < $n; $i++) {
    echo match ($shape) {
        'append-concat' => "\$a[] = ['message' => 'm$i', 'count' => 1, 'path' => __DIR__ . '/File$i.php'];\n",
        'append-var' => "\$a[] = ['message' => 'm$i', 'path' => \$x . '/File$i.php'];\n",
        'append-call' => "\$a[] = ['message' => strtolower(\$x), 'path' => trim(\$x)];\n",
        'append-scalar' => "\$a[] = \$x . 'k$i';\n",
        'key-shape' => "\$a['k$i'] = ['message' => 'm$i', 'path' => \$x . '/File$i.php'];\n",
        'mixed-keys' => "\$a['k$i'] = ['path' => \$x . '/File$i.php'];\n\$a[] = ['path' => \$x . 'b$i'];\n",
        'nested-write' => "\$a['g'][] = ['path' => \$x . '/File$i.php'];\n",
        'deep-key' => "\$a['g" . ($i % 50) . "']['k$i']['path'] = \$x . '/File$i.php';\n",
        'list-concat' => "    ['message' => 'm$i', 'path' => \$x . '/File$i.php'],\n",
        'map-concat' => "    'k$i' => \$x . '/File$i.php',\n",
        'map-shape' => "    'k$i' => ['message' => 'm$i', 'path' => \$x . '/File$i.php'],\n",
        'nested-config' => "    'k$i' => ['a' => ['b' => ['c' => __DIR__ . '/File$i.php', 'd' => $i]]],\n",
        'concat-literal' => "\$s .= 'some text number $i of a long page';\n",
        'concat-var' => "\$s .= '<p title=\"t$i\">' . \$x . '</p>';\n",
        'repeated-key' => "\$a[\$x]['k$i'] = \$x . '/File$i.php';\n",
        'if-append', 'if-append-long' => "if (\$x === 'k$i') { \$a[] = ['path' => \$x . '/File$i.php']; }\n",
    };
}
if ($list) echo "];\n";
echo "\nreturn [\$a, \$s];\n";

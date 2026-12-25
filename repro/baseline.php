<?php
// php baseline.php <shape> <items>: a PHPStan baseline, `$ignoreErrors[] = [...]` once per item.
echo "<?php\n\n\$ignoreErrors = [];\n";
for ($i = 0; $i < (int) $argv[2]; $i++) {
    echo match ($argv[1]) {
        'append-concat' => "\$ignoreErrors[] = [\n    'message' => '#^Message number $i\$#',\n    'count' => 1,\n    'path' => __DIR__ . '/../src/File$i.php',\n];\n",
        'append-plain' => "\$ignoreErrors[] = [\n    'message' => '#^Message number $i\$#',\n    'count' => 1,\n    'path' => '/src/File$i.php',\n];\n",
        'append-literal' => "\$ignoreErrors[] = 'Message number $i';\n",
    };
}
echo "\nreturn ['parameters' => ['ignoreErrors' => \$ignoreErrors]];\n";

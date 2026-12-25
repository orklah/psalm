<?php // adds a counter to Type::combineUnionTypes() of a checkout, for the runs that count (not the timed ones)
$f = $argv[1] . '/src/Psalm/Type.php';
$s = file_get_contents($f);
$from = "        if (\$type_1->parent_nodes || \$type_2->parent_nodes) {\n            \$combined_type->parent_nodes = DataFlowNode::combineParentNodes(\n                \$type_1->parent_nodes,\n                \$type_2->parent_nodes,\n            );\n";
substr_count($s, $from) === 1 or exit(1);
$s = str_replace($from, $from . "            \\W2Count::\$calls++;\n            \\W2Count::\$nodes += count(\$combined_type->parent_nodes);\n", $s);
file_put_contents($f, $s . "\n");
file_put_contents($argv[1] . '/src/w2count.php', '<?php final class W2Count { public static int $calls = 0; public static int $nodes = 0; }
register_shutdown_function(static function (): void { fwrite(STDERR, "W2COUNT " . W2Count::$calls . " " . W2Count::$nodes . "\n"); });');
$p = $argv[1] . '/psalm';
file_put_contents($p, preg_replace('/^namespace Psalm;$/m', "namespace Psalm;\nrequire __DIR__ . '/src/w2count.php';", file_get_contents($p), 1));

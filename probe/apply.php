<?php
$f = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowGraph.php'; $s = file_get_contents($f);
$s = str_replace("        \$this->nodes[\$node->id] = \$node;\n        \$this->added_nodes", "        \\NodeProbe::see(\$node->id, \$node->label, \$node->code_location, 0);\n        \$this->nodes[\$node->id] = \$node;\n        \$this->added_nodes", $s, $n); if ($n !== 1) exit(1);
$s = preg_replace('/(public function __construct\(\)\s*\{)/', "$1 \\NodeProbe::reset();", $s, 1, $n); if ($n !== 1) exit(2);
file_put_contents($f, $s);

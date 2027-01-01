<?php
$p = $argv[1] . '/src/Psalm/Internal/';
$f = $p . 'DataFlow/DataFlowNode.php'; $s = file_get_contents($f);
$s = str_replace("            \$id .= TaintFlowGraph::SPECIALIZATION_SEPARATOR . \$specialization_key;\n        }\n", "            \$id .= TaintFlowGraph::SPECIALIZATION_SEPARATOR . \$specialization_key;\n        }\n        \\NodeProbe::see(\$id, \$label, \$code_location, \$taints);\n", $s, $n); if ($n !== 1) exit(1);
file_put_contents($f, $s);
$f = $p . 'Codebase/TaintFlowGraph.php'; $s = file_get_contents($f);
$s = preg_replace('/(public function __construct\(\)\s*\{)/', "$1 \\NodeProbe::reset();", $s, 1, $n); if ($n !== 1) exit(2);
file_put_contents($f, $s);

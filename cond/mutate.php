<?php
// Removes one line of the change, to find the functions whose result depends on it
[, $dir, $m] = $argv; $f = "$dir/src/Psalm/Internal/Analyzer/Statements/Block/IfConditionalAnalyzer.php"; $c = file_get_contents($f);
[$a, $b] = [
    'negations' => ["        if (\$analyzes_first_operand_once) {\n            \$outer_context->calculateClauseNegations();\n        }\n", ''],
    'slice' => ["                        count(\$if_conditional_context->reconciled_expression_clauses),\n", "                        0,\n"],
    'body' => ["            \$outer_context->if_body_context = \$if_context;\n", ''],
    'body-after' => ["                    \$context_after_first_operand->if_body_context = \$if_context;\n", ''],
][$m];
if (substr_count($c, $a) !== 1) { exit(1); }
file_put_contents($f, str_replace($a, $b, $c));

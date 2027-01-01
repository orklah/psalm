<?php
// php instrument.php <psalm dir>: logs the input and the growth of getPotentialDynamicMethodCalls()
$f = $argv[1] . '/src/Psalm/Internal/Codebase/ClassLikes.php';
$s = file_get_contents($f);
$a = "        \$potential_calls = [];\n        \$code_use_graph = \$this->file_reference_provider->code_use_graph;\n\n        foreach (\$this->getProjectClassLikes() as \$fq_class_name_lc => \$class_storage) {\n";
if (substr_count($s, $a) !== 1) exit("anchor\n");
file_put_contents($f, str_replace($a, "        \\dynamic_calls_log(\$mixed_member_names); \$step = 0;\n" . $a . "            \\dynamic_calls_step(++\$step, \$potential_calls, \$fq_class_name_lc);\n", $s));

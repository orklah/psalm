<?php
// php patch.php <psalm dir>: lets psalter reuse the bodies of included files, and the parsed file between its methods
function edit(string $f, string $from, string $to): void { $s = file_get_contents($f); if (substr_count($s, $from) !== 1) { echo "anchor $f\n"; exit(1); } file_put_contents($f, str_replace($from, $to, $s)); }
$d = $argv[1] . '/src/Psalm/Internal/Analyzer/';
edit($d . 'IncludedBodies.php', "return !\$codebase->alter_code\n            && !\$codebase->store_node_types", "return !\$codebase->store_node_types");
edit($d . 'ProjectAnalyzer.php', "\$stmts = \$this->codebase->getStatementsForFile(\n            \$file_analyzer->getFilePath(),\n        );\n\n        \$file_analyzer->populateCheckers(\$stmts, false);\n\n        \$function_analyzer", "\$stmts = \$this->getStatementsForMutations(\$file_analyzer->getFilePath());\n\n        \$file_analyzer->populateCheckers(\$stmts, false);\n\n        \$function_analyzer");

<?php
// Marks the parts of ClassLikes::consolidateAnalyzedData() for prepend.php: php instrument.php <psalm dir>
$file = "$argv[1]/src/Psalm/Internal/Codebase/ClassLikes.php";
$code = str_replace("\r", '', file_get_contents($file));
$marks = [
    'start' => '        $this->rebuildStructuralEdges($code_use_graph);',
    'rebuildStructuralEdges' => '        // A method called with a dynamic name is only possibly called, but what',
    'getPotentialDynamicMethodCalls' => '        $code_use_graph->resolve(function (string $node_id): bool {',
    'resolve' => '        // A dynamic entry point remains possibly unused even if it is also',
    'dynamic_entry_nodes' => '        $suggest_purity_annotations = $project_analyzer->suggestsPurityAnnotations();',
];
foreach ($marks as $name => $needle) {
    if (substr_count($code, $needle) !== 1) {
        fwrite(STDERR, "not found once: $needle\n");
        exit(1);
    }
    $code = str_replace($needle, "        \\unused_code_mark('$name', \$code_use_graph);\n$needle", $code);
}
$next = strpos($code, '    private static function checkClassMustBeFinal(');
$end = strrpos(substr($code, 0, $next), "\n    }\n");
$code = substr($code, 0, $end) . "\n        \\unused_code_mark('checks', \$code_use_graph);" . substr($code, $end);
file_put_contents($file, $code);

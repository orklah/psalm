<?php

// php patch.php <psalm dir>: switches read from the environment (FC_PROBE, FC_OFF)
$put = static function (string $file, string $after, string $code): void {
    $s = file_get_contents($file);
    if (substr_count($s, $after) !== 1) {
        fwrite(STDERR, "not found once in $file: $after\n");
        exit(1);
    }
    file_put_contents($file, str_replace($after, $code, $s));
};
$src = $argv[1] . '/src/Psalm/Internal/';
$line = '            $codebase->taint_flow_graph->connectSinksAndSources($codebase->progress);';
$put($src . 'Codebase/Analyzer.php', $line,
    "            if (getenv('FC_PROBE')) {\n                (require getenv('FC_PROBE'))(\$codebase->taint_flow_graph, \$codebase->progress);\n            }\n" . $line);
$line = "        if (\$codebase->taint_flow_graph === null\n            // a call in a file the taint analysis ignores";
$put($src . 'Analyzer/InheritedMethodTaints.php', $line, "        if (getenv('FC_OFF') === 'inherited') {\n            return null;\n        }\n\n" . $line);
$line = "        \$reports_property_not_set = \$config->reportIssueInFile(\n            'PropertyNotSetInConstructor',";
$put($src . 'Analyzer/ClassAnalyzer.php', $line, "        if (getenv('FC_OFF') === 'init') {\n            return;\n        }\n\n" . $line);
$line = "        if (\$this->closure_calls !== [] && \$this->closure_params !== []) {";
$put($src . 'Codebase/TaintFlowGraph.php', $line, "        if (getenv('FC_OFF') !== 'closures' && \$this->closure_calls !== [] && \$this->closure_params !== []) {");
$line = "\$this->connectTimingComparisons(\$codebase, \$this->takeKeySinks());";
$put($src . 'Codebase/TaintFlowGraph.php', $line, "\$key_sinks = \$this->takeKeySinks();\n        if (getenv('FC_OFF') !== 'timing') {\n            \$this->connectTimingComparisons(\$codebase, \$key_sinks);\n        }");

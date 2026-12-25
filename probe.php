<?php
// Usage: php probe.php <psalm dir>: counts and times the analysis of files and function bodies, and adds the modes tried.
$s = $argv[1] . '/src/Psalm/Internal/';
$edit = static function (string $f, string $a, string $b) use ($s): void {
    $c = str_replace($a, $b, file_get_contents($s . $f), $n);
    if ($n !== 1) { fwrite(STDERR, "$f: $n replacements of $a\n"); exit(1); }
    file_put_contents($s . $f, $c);
};
$edit('Analyzer/Statements/Expression/IncludeAnalyzer.php', '            $include_file_analyzer->analyze($context, $statements_analyzer->global_context);',
    '            \W5Probe::enterFile($path_to_file, $file_analyzer->getRootFilePath());' . "\n" . '            try { $include_file_analyzer->analyze($context, $statements_analyzer->global_context); } finally { \W5Probe::leave(); }');
$edit('Codebase/Analyzer.php', '$file_analyzer->analyze();', '\W5Probe::enterFile($file_path, null); $file_analyzer->analyze(); \W5Probe::leave();');
$edit('Analyzer/FunctionLikeAnalyzer.php', "    public function analyze(\n        Context \$context,\n        NodeDataProvider \$type_provider,\n        ?Context \$global_context = null,\n        bool \$add_mutations = false,\n        array &\$byref_vars = [],\n    ): ?bool {\n",
    "    public function analyze(\n        Context \$context,\n        NodeDataProvider \$type_provider,\n        ?Context \$global_context = null,\n        bool \$add_mutations = false,\n        array &\$byref_vars = [],\n    ): ?bool {\n"
    . "        \$w5 = !\$this instanceof ClosureAnalyzer;\n"
    . "        if (\$w5 && !\$add_mutations && \W5Probe::skipsBody(\$this->getFilePath(), \$this->getRootFilePath())) { return null; }\n"
    . "        if (\$w5) { \W5Probe::enterBody(\$this->getFilePath() . '::' . (\$this->storage->cased_name ?? '?')); }\n"
    . "        try { return \$this->w5Analyze(\$context, \$type_provider, \$global_context, \$add_mutations, \$byref_vars); } finally { if (\$w5) { \W5Probe::leave(); } }\n    }\n\n"
    . "    private function w5Analyze(\n        Context \$context,\n        NodeDataProvider \$type_provider,\n        ?Context \$global_context = null,\n        bool \$add_mutations = false,\n        array &\$byref_vars = [],\n    ): ?bool {\n");
$edit('Scanner/FileScanner.php', '        foreach ($stmts as $stmt) {
            if (!$stmt instanceof PhpParser\Node\Stmt\ClassLike', '        foreach (\W5Probe::statements($stmts) as $stmt) {
            if (!$stmt instanceof PhpParser\Node\Stmt\ClassLike');

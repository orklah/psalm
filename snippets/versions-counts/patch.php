<?php

// php patch.php <psalm checkout>: counts the calls of some methods (see prepend.php)
$src = $argv[1] . '/src/Psalm/Internal/';
$plain = static fn(string $name): string => "\PsalmCounts::\$n['$name'] = (\PsalmCounts::\$n['$name'] ?? 0) + 1;";
foreach ([
    ['Analyzer/Statements/ExpressionAnalyzer.php', 'handleExpression', '\PsalmCounts::expression($statements_analyzer, $stmt);'],
    ['Analyzer/FunctionLikeAnalyzer.php', 'analyze', '\PsalmCounts::functionLike($this->function, $this);'],
    ['Analyzer/Statements/Block/LoopAnalyzer.php', 'analyze', $plain('loops')],
    ['Type/TypeCombiner.php', 'combine', $plain('type combinations')],
    ['Type/Comparator/UnionTypeComparator.php', 'isContainedBy', $plain('union comparisons')],
    ['Codebase/TaintFlowGraph.php', 'addNode', $plain('taint nodes added')],
    ['Codebase/TaintFlowGraph.php', 'addPath', $plain('taint paths added')],
    ['Provider/ClassLikeStorageProvider.php', 'get', $plain('class storage reads')],
] as [$file, $method, $code]) {
    $php = file_get_contents($src . $file);
    $php = preg_replace_callback(
        '/function ' . $method . '\([^{]*\{\n/',
        static fn(array $m): string => $m[0] . '        ' . $code . "\n",
        $php,
        1,
        $count,
    );
    if ($count !== 1) {
        fwrite(STDERR, "$file: $method() not found\n");
        exit(1);
    }
    file_put_contents($src . $file, $php);
}

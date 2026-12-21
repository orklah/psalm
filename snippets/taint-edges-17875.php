<?php

// php taint-edges-17875.php psalm-dir: makes that Psalm write the edges of its taint graph to $EDGES before resolving it.

$file = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowGraph.php';
$code = file_get_contents($file);
$anchor = "        \$progress->startPhase(Phase::TAINT_GRAPH_RESOLUTION);\n";
$position = strpos($code, $anchor, strpos($code, 'function connectSinksAndSources'));
$dump = <<<'PHP'
        $dump = fopen((string) getenv('EDGES'), 'w');
        foreach ($this->forward_edges as $from => $destinations) {
            foreach ($destinations as $to => $path) {
                fwrite($dump, $from . '  =>  ' . $to . '  [' . $path->type . "]\n");
            }
        }
        fclose($dump);

PHP;
file_put_contents($file, substr_replace($code, $dump, $position, 0));

<?php
// php bound-globals-probe.php <psalm dir>: makes TaintFlowGraph::hasPlainPaths() count its answers in $PROBE_OUT, and the
// skips after which the path from the global to $GLOBALS isn't the one getGlobalNode() would add
$file = $argv[1] . '/src/Psalm/Internal/Codebase/TaintFlowGraph.php';
$code = file_get_contents($file);
$at = strpos($code, 'public function hasPlainPaths(');
$head = substr($code, 0, $at);
$tail = substr($code, $at);
$tail = preg_replace('/return false;/', 'self::probe("added"); return false;', $tail, 1, $a);
$tail = preg_replace('/return true;/', <<<'C'
self::probe("skipped");
        $globals = $this->forward_edges[$to->id]['$GLOBALS'] ?? null;
        if ($globals !== $this->getPath('arrayvalue-assignment-' . substr($to->id, strlen('$GLOBALS['), -1), 0)
            || !isset($this->nodes[$to->id], $this->nodes['$GLOBALS'])
        ) {
            self::probe("wrong " . $to->id . ' ' . ($globals->type ?? 'none'));
        }
        return true;
C, $tail, 1, $b);
$tail = 'private static array $probe = [];
    private static function probe(string $k): void
    {
        if (self::$probe === []) {
            register_shutdown_function(static function (): void {
                file_put_contents(getenv("PROBE_OUT"), json_encode(self::$probe) . "\n", FILE_APPEND);
            });
        }
        self::$probe[$k] = (self::$probe[$k] ?? 0) + 1;
    }
    ' . $tail;
if ($a !== 1 || $b !== 1) { exit(1); }
file_put_contents($file, $head . $tail);
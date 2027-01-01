<?php
// php patch2.php <psalm dir> <base|fix>
function edit(string $f, string $from, string $to): void { $s = file_get_contents($f); if (substr_count($s, $from) !== 1) { echo "anchor $f\n"; exit(1); } file_put_contents($f, str_replace($from, $to, $s)); }
$d = $argv[1] . '/src/Psalm/Internal/';
if ($argv[2] === 'fix') {
    edit($d . 'Analyzer/IncludedBodies.php', "return !\$codebase->alter_code\n            && !\$codebase->store_node_types", "return !\$codebase->store_node_types");
}
edit($d . 'Codebase/Analyzer.php', "        \$this->possible_method_param_types[\$method_id_lc][\$offset] = self::combinePossibleParamTypes(\n", <<<'P'
        if ($method_id_lc === 'zm\zm_object::changes' && $offset === 0) {
            $at = '?';
            foreach (debug_backtrace() as $frame) {
                if (($frame['object'] ?? null) instanceof \Psalm\Internal\Analyzer\StatementsAnalyzer) {
                    $at = $frame['object']->getFilePath();
                    break;
                }
                foreach ($frame['args'] ?? [] as $arg) {
                    if ($arg instanceof \Psalm\Internal\Analyzer\StatementsAnalyzer) {
                        $at = $arg->getFilePath();
                        break 2;
                    }
                }
            }
            $old = $this->possible_method_param_types[$method_id_lc][$offset] ?? null;
            file_put_contents('/tmp/dbg', $at . "\n  new " . $type::class . ($type->failed_reconciliation ? ' FAILED ' : ' ') . $type->getId()
                . "\n  old " . ($old === null ? '-' : $old::class . ($old->failed_reconciliation ? ' FAILED ' : ' ') . $old->getId()) . "\n", FILE_APPEND);
        }

        $this->possible_method_param_types[$method_id_lc][$offset] = self::combinePossibleParamTypes(

P);
edit($d . 'Analyzer/FunctionLikeAnalyzer.php', "        \$manipulator->setParamType(\n", <<<'P'
        if ($param_name === 'new_values') {
            file_put_contents('/tmp/dbg', 'WRITE ' . $inferred_return_type::class . ' ' . $inferred_return_type->getId() . "\n", FILE_APPEND);
        }
        $manipulator->setParamType(

P);

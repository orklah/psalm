<?php
// Probe: drops the empty statement a group of cases without statements falls through.
$file = $argv[1] . '/src/Psalm/Internal/Analyzer/Statements/Block/SwitchCaseAnalyzer.php';
$code = file_get_contents($file);
$anchor = '        $last_label_expr = $case_equality_expr;' . "\n";
if (substr_count($code, $anchor) !== 1) {
    fwrite(STDERR, "anchor not found\n");
    exit(1);
}
file_put_contents($file, str_replace($anchor, <<<'PHP'
        if ($fall_through_if && !$fall_through_if->stmts) {
            $fall_through_if = null;
            $case_stmts = $case->stmts;
        }


PHP . $anchor, $code));

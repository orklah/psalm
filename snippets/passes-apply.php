<?php
// passes-apply.php <psalm checkout>: makes FunctionLikeAnalyzer::analyze() log each pass over the function-likes listed
// in PROBE_IDS (comma-separated, lowercase ids) to PROBE_OUT, as JSON lines: context flags and the call stack.
[, $root] = $argv;

$file = $root . '/src/Psalm/Internal/Analyzer/FunctionLikeAnalyzer.php';
$anchor = "        \$function_stmts = \$this->function->getStmts() ?: [];\n";
$code = file_get_contents($file);
if (substr_count($code, $anchor) !== 1) {
    fwrite(STDERR, "anchor not found exactly once\n");
    exit(1);
}

$probe = <<<'PHP'
        if (($probe_ids = getenv('PROBE_IDS')) !== false
            && in_array(strtolower($this->getId()), explode(',', $probe_ids), true)
        ) {
            $probe_bt = [];
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40) as $probe_f) {
                $probe_c = isset($probe_f['class']) ? substr((string) strrchr('\\' . $probe_f['class'], '\\'), 1) . '::' : '';
                $probe_bt[] = $probe_c . $probe_f['function'] . ':' . ($probe_f['line'] ?? '');
            }
            file_put_contents((string) getenv('PROBE_OUT'), json_encode([
                'id' => $this->getId(),
                'init' => $context->collect_initializations,
                'nonpriv' => $context->collect_nonprivate_initializations,
                'mut' => $context->collect_mutations,
                'self' => $context->self,
                'calling' => $context->calling_method_id,
                'root' => $this->getRootFilePath(),
                'bt' => $probe_bt,
            ]) . "\n", FILE_APPEND);
        }

PHP;

file_put_contents($file, str_replace($anchor, $probe . $anchor, $code));
echo "probe inserted\n";

<?php
// Logs where Psalter decides a fix: the calls that lead to it and whether the issues of the pass are recorded
$root = $argv[1];
$patch = static function (string $file, string $signature, string $what) use ($root): void {
    $code = file_get_contents("$root/$file");
    $at = strpos($code, $signature);
    $brace = strpos($code, '{', $at);
    $log = "\n\$f = [];\nforeach (debug_backtrace(0) as \$t) {\$f[] = (\$t['class'] ?? '') . '::' . \$t['function'] . ':' . (\$t['line'] ?? 0);}\n"
        . "file_put_contents('/tmp/trace.log', $what . ' recording=' . (int) \\Psalm\\IssueBuffer::isRecording() . ' ' . implode(' < ', \$f) . \"\\n\", FILE_APPEND);\n";
    file_put_contents("$root/$file", substr_replace($code, $log, $brace + 1, 0));
};
$patch('src/Psalm/Internal/Analyzer/StatementsAnalyzer.php', 'function addVariableInitialization(', "'init ' . \$this->getFilePath() . ' ' . \$var_id");
$patch('src/Psalm/Internal/FileManipulation/FileManipulationBuffer.php', 'function addVarAnnotationToRemove(', "'var ' . \$code_location->file_path . ':' . \$code_location->raw_line_number");

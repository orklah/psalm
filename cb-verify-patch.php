<?php
// cb-verify-patch.php <psalm dir>: makes Psalm dump its taint graph and its mutation levels before the resolution (CB_OUT),
// and analyze all the bodies again (CB_NO_REPLAY)
$d = $argv[1] . '/src/Psalm/Internal/';
$sub = static function (string $f, string $a, string $b) use ($d): void {
    $s = file_get_contents($d . $f);
    if (substr_count($s, $a) !== 1) {
        fwrite(STDERR, "$f: $a\n");
        exit(1);
    }
    file_put_contents($d . $f, str_replace($a, $b, $s));
};
$sub('Codebase/Analyzer.php', "            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler", "            require '" . __DIR__ . "/cb-verify-dump.php';\n            TypeTokenizer::clearCache();\n            FunctionLikeAnalyzer::clearCache();\n            InternalCallMapHandler::clearCache();\n            Reconciler");
$f = 'Analyzer/TraitBodyReplays.php';
$sub($f, "        if (!self::\$is_enabled\n", "        if (getenv('CB_NO_REPLAY') !== false\n");
$s = file_get_contents($d . $f);
if (str_contains($s, 'function run(')) {
    $sub($f, "            if (\$key === null) {\n                \$analyze();", "            if (\$key === null) {\n                @++\$GLOBALS['cb_no_key'][(\$statements_analyzer === null ? 'trait ' : 'inherited ') . ((self::\$class_keys[\$class] ?? null) === null ? 'class ' : 'names ') . \$class];\n                \$analyze();");
} else {
    $sub($f, "        if (\$key === null) {\n", "        if (\$key === null) {\n            @++\$GLOBALS['cb_no_key'][\$method_id];\n");
}

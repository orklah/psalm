<?php
// mm-apply.php <psalm checkout>: inserts the MmProbe calls (snippets/mm-prepend.php). Each anchor must occur once.
[, $root] = $argv;

$edits = [
    'src/Psalm/Internal/Analyzer/ClassLikeAnalyzer.php' => [[
        "    public function getMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n",
        "    public function getMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n"
        . "        \$probe = \\MmProbe::start(\$this->fq_class_name, \$method_name, \$context);\n"
        . "        try {\n            \$this->probedGetMethodMutations(\$method_name, \$context);\n"
        . "        } finally {\n            \\MmProbe::end(\$probe);\n        }\n    }\n\n"
        . "    public function probedGetMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n",
    ]],
    'src/Psalm/Internal/Analyzer/Statements/Expression/CallAnalyzer.php' => [[
        "            \$context->initialized_methods[(string) \$declaring_method_id] = true;\n",
        "            \$context->initialized_methods[(string) \$declaring_method_id] = true;\n"
        . "            \\MmProbe::\$why = \$context->inside_loop ? 'loop' : 'other';\n",
    ]],
    'src/Psalm/Internal/Analyzer/Statements/Expression/Call/StaticMethod/ExistingAtomicStaticCallAnalyzer.php' => [[
        "                    \$context->initialized_methods[(string) \$appearing_method_id] = true;\n",
        "                    \$context->initialized_methods[(string) \$appearing_method_id] = true;\n"
        . "                    \\MmProbe::\$why = \$context->inside_loop ? 'loop' : 'other';\n",
    ]],
];

$out = [];
foreach ($edits as $file => $pairs) {
    $code = file_get_contents("$root/$file");
    foreach ($pairs as [$old, $new]) {
        $n = substr_count($code, $old);
        if ($n !== 1) {
            fwrite(STDERR, "mm-apply: $file: anchor found $n times:\n$old\n");
            exit(1);
        }
        $code = str_replace($old, $new, $code);
    }
    $out[$file] = $code;
}
foreach ($out as $file => $code) {
    file_put_contents("$root/$file", $code);
}
echo "mm-apply: patched " . implode(', ', array_keys($out)) . "\n";

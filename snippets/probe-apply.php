<?php
// probe-apply.php <psalm checkout>: inserts the PsalmProbe calls (snippets/probe-prepend.php) into a Psalm checkout.
// Each anchor must occur exactly once, or nothing is written.
[, $root] = $argv;

$edits = [
    'src/Psalm/Internal/Analyzer/ClassLikeAnalyzer.php' => [[
        "    public function getMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n",
        "    public function getMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n"
        . "        \$probe = \\PsalmProbe::mutStart(\$this->fq_class_name, \$method_name, \$context);\n"
        . "        try {\n            \$this->probedGetMethodMutations(\$method_name, \$context);\n"
        . "        } finally {\n            \\PsalmProbe::mutEnd(\$probe, \$context);\n        }\n    }\n\n"
        . "    public function probedGetMethodMutations(\n        string \$method_name,\n        Context \$context,\n    ): void {\n",
    ]],
    'src/Psalm/Internal/Codebase/TaintFlowGraph.php' => [
        [
            "        \$reaching = \$this->getNodesReachingGeneratorSentNodes(\$reverse);\n",
            "        \$probe_t0 = hrtime(true);\n        \$reaching = \$this->getNodesReachingGeneratorSentNodes(\$reverse);\n",
        ],
        [
            "            \$send_node = \$this->table->decode(\$send_id, \$this->nodes[\$send_id]);\n",
            "            \$probe = \\PsalmProbe::genStart(\$generator_ids);\n"
            . "            \$send_node = \$this->table->decode(\$send_id, \$this->nodes[\$send_id]);\n",
        ],
        [
            "                if (isset(\$this->generator_sent_nodes[\$unspecialized_id])) {\n                    \$new_predecessors",
            "                if (isset(\$this->generator_sent_nodes[\$unspecialized_id])) {\n"
            . "                    \\PsalmProbe::\$gen_hits[] = \$unspecialized_id . '|' . (\$specialization_key ?? '');\n"
            . "                    \$new_predecessors",
        ],
        [
            "                    \$queue[] = [\$from_id, \$from_calls, \$from_key];\n                }\n            }\n        }\n    }\n",
            "                    \$queue[] = [\$from_id, \$from_calls, \$from_key];\n                }\n            }\n"
            . "            \\PsalmProbe::genEnd(\$probe, count(\$searched));\n        }\n"
            . "        \\PsalmProbe::genTotal((hrtime(true) - \$probe_t0) / 1e6);\n    }\n",
        ],
        [
            "        \$this->nodes[\$node->id] = \$this->table->encode(\$node);\n\n        if (\$node->unspecialized_id !== null) {\n",
            "        \$probe_t0 = hrtime(true);\n        \$probe_encoded = \$this->table->encode(\$node);\n"
            . "        \\PsalmProbe::node(\$node, \$probe_encoded, \$this->nodes[\$node->id] ?? null, hrtime(true) - \$probe_t0);\n"
            . "        \$this->nodes[\$node->id] = \$probe_encoded;\n\n        if (\$node->unspecialized_id !== null) {\n",
        ],
    ],
    'src/Psalm/Internal/DataFlow/NodeTable.php' => [[
        "            \$state = \$code_location->getCompactState();\n",
        "            \$probe_t0 = hrtime(true);\n            \$state = \$code_location->getCompactState();\n"
        . "            \\PsalmProbe::compact(\$code_location, \$state, hrtime(true) - \$probe_t0);\n",
    ]],
];

$out = [];
foreach ($edits as $file => $pairs) {
    $code = file_get_contents("$root/$file");
    foreach ($pairs as [$old, $new]) {
        $n = substr_count($code, $old);
        if ($n !== 1) {
            fwrite(STDERR, "probe-apply: $file: anchor found $n times:\n$old\n");
            exit(1);
        }
        $code = str_replace($old, $new, $code);
    }
    $out[$file] = $code;
}
foreach ($out as $file => $code) {
    file_put_contents("$root/$file", $code);
}
echo "probe-apply: patched " . implode(', ', array_keys($out)) . "\n";

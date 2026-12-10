<?php
// Adds counters to TypeExpander::expandParamType() (vimeo/psalm, branch memo-param-type-expansion): calls, memo hits and
// misses, skipped calls, and on every hit a fresh expansion compared with the memoized one. Written as JSON at exit to
// the file named by PARAM_EXPAND_STATS. Usage: php param-expand-probe.php path/to/TypeExpander.php
$file = $argv[1];
$src = file_get_contents($file);

$replace = static function (string $from, string $to) use (&$src): void {
    if (substr_count($src, $from) !== 1) {
        fwrite(STDERR, "not unique: $from\n");
        exit(1);
    }
    $src = str_replace($from, $to, $src);
};

$replace(
    "        bool \$final,\n    ): Union {\n        if (\$static_class_type instanceof TNamedObject) {\n",
    "        bool \$final,\n    ): Union {\n"
    . "        static \$stats = null;\n"
    . "        if (\$stats === null) {\n"
    . "            \$stats = ['calls' => 0, 'object_static' => 0, 'type_variable' => 0, 'hits' => 0, 'misses' => 0,\n"
    . "                'mismatches' => 0, 'samples' => [], 'types' => 0, 'keys' => 0];\n"
    . "            register_shutdown_function(static function () use (&\$stats): void {\n"
    . "                \$f = getenv('PARAM_EXPAND_STATS');\n"
    . "                if (\$f) {\n"
    . "                    file_put_contents(\$f, json_encode(\$stats, JSON_PRETTY_PRINT) . \"\\n\", FILE_APPEND);\n"
    . "                }\n"
    . "            });\n"
    . "        }\n"
    . "        \$stats['calls']++;\n"
    . "        \$sig = static fn(Union \$u): string => \$u->getId(true) . '|' . (int) \$u->from_docblock . (int) \$u->possibly_undefined\n"
    . "            . (int) \$u->ignore_nullable_issues . (int) \$u->ignore_falsable_issues . (int) \$u->by_ref\n"
    . "            . (int) \$u->had_template . (int) \$u->explicit_never . '|' . \$u->int_mask_bits . '|' . count(\$u->parent_nodes)\n"
    . "            . '|' . implode(',', array_map(static fn(\\Psalm\\Type\\Atomic \$a): string => \$a::class . (int) \$a->from_docblock, \$u->getAtomicTypes()));\n"
    . "        if (\$static_class_type instanceof TNamedObject) {\n"
    . "            \$stats['object_static']++;\n",
);

$replace(
    "            \$expansions[\$param_type] = \$type_variable_visitor->matches() ? false : [];\n        }\n",
    "            \$expansions[\$param_type] = \$type_variable_visitor->matches() ? false : [];\n"
    . "            \$stats['types']++;\n"
    . "        }\n"
    . "        if (\$expansions[\$param_type] === false) {\n"
    . "            \$stats['type_variable']++;\n"
    . "        }\n",
);

$replace(
    "        if (\$by_arguments !== false && isset(\$by_arguments[\$key])) {\n            return \$by_arguments[\$key];\n        }\n",
    "        if (\$by_arguments !== false && isset(\$by_arguments[\$key])) {\n"
    . "            \$stats['hits']++;\n"
    . "            \$fresh = self::expandUnion(\$codebase, \$param_type, \$self_class, \$static_class_type, \$parent_class,\n"
    . "                true, false, \$final, true);\n"
    . "            if (\$sig(\$fresh) !== \$sig(\$by_arguments[\$key])) {\n"
    . "                \$stats['mismatches']++;\n"
    . "                if (count(\$stats['samples']) < 50) {\n"
    . "                    \$stats['samples'][] = [\$param_type->getId(), \$key, \$sig(\$by_arguments[\$key]), \$sig(\$fresh)];\n"
    . "                }\n"
    . "            }\n"
    . "            return \$by_arguments[\$key];\n"
    . "        }\n"
    . "        if (\$by_arguments !== false) {\n"
    . "            \$stats['misses']++;\n"
    . "            \$stats['keys']++;\n"
    . "        }\n",
);

file_put_contents($file, $src);

<?php
// memo-apply.php <psalm checkout>: wraps the hot type functions with PsalmMemo (snippets/memo-prepend.php).
[, $root] = $argv;

// file, function, label, key expression (null = not counted as cacheable)
$targets = [
    ['Type.php', 'combineUnionTypes', '[$type_1, $type_2, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $possibly_undefined]', 'true'],
    ['Internal/Type/TypeCombiner.php', 'combine', '[$types, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $overwrite_array_values]', 'count($types) > 1'],
    ['Internal/Type/Comparator/UnionTypeComparator.php', 'isContainedBy', '[$input_type, $container_type, $ignore_null, $ignore_false, $union_comparison_result !== null, $allow_interface_equality, $allow_float_int_equality]', 'true'],
    ['Internal/Type/Comparator/AtomicTypeComparator.php', 'isContainedBy', '[$input_type_part, $container_type_part, $atomic_comparison_result !== null, $allow_interface_equality, $allow_float_int_equality]', 'true'],
    ['Internal/Type/TypeExpander.php', 'expandUnion', '[$return_type, $self_class, $static_class_type, $parent_class, $evaluate_class_constants, $evaluate_conditional_types, $final, $expand_generic, $expand_templates, $throw_on_unresolvable_constant]', 'true'],
    ['Internal/Type/TemplateInferredTypeReplacer.php', 'replace', '[$union, $template_result, $template_result->lower_bounds]', 'true'],
    ['Internal/Codebase/Methods.php', 'getMethodParams', '[(string) $method_id, $args]', 'true'],
    ['Internal/Codebase/Methods.php', 'getMethodReturnType', '[(string) $method_id, $self_class, $args, $template_result]', 'true'],
    ['Internal/Codebase/Methods.php', 'methodExists', '[(string) $method_id, $use_method_existence_provider, $with_pseudo]', 'true'],
    ['Internal/Algebra.php', 'simplifyCNF', '[$clauses]', 'count($clauses) > 1'],
];

foreach ($targets as [$file, $name, $key, $when]) {
    $path = "$root/src/Psalm/$file";
    if (!is_file($path) && $name === 'simplifyCNF') {
        $path = "$root/src/Psalm/Internal/Algebra/Algebra.php";
    }
    $code = file_get_contents($path);
    $n = preg_match_all('/^    public (static )?function ' . $name . '\(.*?\{\n/ms', $code, $m);
    if ($n !== 1) {
        fwrite(STDERR, "memo-apply: $file $name found $n times\n");
        exit(1);
    }
    $signature = $m[0][0];
    $static = $m[1][0] !== '';
    preg_match_all('/\$(\w+)/', $signature, $params);
    $args = implode(', ', array_map(static fn(string $p): string => '$' . $p, $params[1]));
    $label = basename($file, '.php') . '::' . $name;
    $probed = 'probed' . ucfirst($name);
    $wrapper = $signature
        . "        if (!($when)) {\n            return " . ($static ? 'self::' : '$this->') . "$probed($args);\n        }\n"
        . "        \$probe_frame = \\PsalmMemo::start('$label', $key);\n        \$probe_result = null;\n"
        . "        try {\n            return \$probe_result = " . ($static ? 'self::' : '$this->') . "$probed($args);\n"
        . "        } finally {\n            \\PsalmMemo::end(\$probe_frame, \$probe_result);\n        }\n    }\n\n"
        . str_replace("function $name(", "function $probed(", $signature);
    file_put_contents($path, str_replace($signature, $wrapper, $code));
    echo "memo-apply: $label\n";
}

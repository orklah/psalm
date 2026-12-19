<?php
// verify-apply.php <psalm checkout>: wherever Type::combineUnions() skips the combiner because both unions have the same
// types, also runs it and logs to NW_VERIFY_OUT (one JSON line per distinct difference, then the totals) what it would give.
[, $root] = $argv;
$file = $root . '/src/Psalm/Type.php';
$code = file_get_contents($file);
$anchor = "            if (!\$type_1->initialized || !\$type_2->initialized) {\n                \$combined_type->initialized = false;";
if (substr_count($code, $anchor) !== 1) { fwrite(STDERR, "anchor not found exactly once\n"); exit(1); }
$call = <<<'PHP'
            if (!self::holdsLiteral($type_1, $type_2, $literal_limit)
                && $type_1->hasSameTypesAs($type_2) && !$type_1->isFromTypeVariable()
            ) {
                \NestedWritesVerify::check($type_1, $combined_type, TypeCombiner::combine(
                    array_merge(array_values($type_1->getAtomicTypes()), array_values($type_2->getAtomicTypes())),
                    $codebase, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $overwrite_array_values,
                ), [$overwrite_empty_array, $allow_mixed_union, $overwrite_array_values]);
            }


PHP;
$code = str_replace($anchor, $call . $anchor, $code);
$code = str_replace("namespace Psalm;\n", "namespace Psalm;\n\nrequire_once " . var_export(str_replace('\\', '/', __DIR__) . '/verify.php', true) . ";\n", $code);
file_put_contents($file, $code);
echo "verification inserted\n";

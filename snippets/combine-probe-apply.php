<?php
// php combine-probe-apply.php <psalm dir>: makes Type::combineUnionTypes() report to CombineProbe.
$file = $argv[1] . '/src/Psalm/Type.php';
$code = file_get_contents($file);
$call = <<<'PHP'
        return self::combineUnions(
            $type_1,
            $type_2,
            $codebase,
            $overwrite_empty_array,
            $allow_mixed_union,
            $literal_limit,
            $possibly_undefined,
            true,
        );
PHP;
$new = <<<'PHP'
        if ($type_1 === null || $type_2 === null || $type_1 === $type_2) {
            return self::combineUnions($type_1, $type_2, $codebase, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $possibly_undefined, true);
        }
        $__repeat = \CombineProbe::isRepeat($type_1, $type_2, var_export([$codebase !== null, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $possibly_undefined], true));
        $__in_repeat = \CombineProbe::$in_repeat > 0;
        \CombineProbe::$in_repeat += (int) $__repeat;
        ++\CombineProbe::$depth;
        $__start = hrtime(true);
        $__result = self::combineUnions($type_1, $type_2, $codebase, $overwrite_empty_array, $allow_mixed_union, $literal_limit, $possibly_undefined, true);
        $__ns = hrtime(true) - $__start;
        --\CombineProbe::$depth;
        \CombineProbe::$in_repeat -= (int) $__repeat;
        \CombineProbe::log($type_1, $type_2, $__result, $__ns, $__repeat, $__in_repeat);
        return $__result;
PHP;
$code = str_replace($call, $new, $code, $count);
if ($count !== 1) {
    fwrite(STDERR, "combineUnionTypes() not found\n");
    exit(1);
}
file_put_contents($file, $code);

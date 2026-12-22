<?php
// variant.php <psalm checkout> <variant>: turns repeated-shape-comparisons into a variant of it
[, $root, $variant] = $argv;
$fetch = "$root/src/Psalm/Internal/Analyzer/Statements/Expression/Fetch/ArrayFetchAnalyzer.php";
$assign = "$root/src/Psalm/Internal/Analyzer/Statements/Expression/Assignment/ArrayAssignmentAnalyzer.php";
$combiner = "$root/src/Psalm/Internal/Type/TypeCombiner.php";
function rep(string $f, string $a, string $b): void {
    $s = file_get_contents($f);
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor not found once in $f: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
}
$read = "if (\$written_shapes === \$type->disjoint_shapes) {\n                return;";
$write = 'if (!$has_several_keys) {
            $written_type = TypeCombiner';
if ($variant === 'write-only') { rep($fetch, $read, "if (false) {\n                return;"); }
if ($variant === 'read-only') { rep($assign, $write, str_replace('!$has', 'false && !$has', $write)); }
if ($variant === 'readd') {
    // the shapes are compared again, the properties are not combined again
    rep($fetch, $read, "if (\$written_shapes === \$type->disjoint_shapes) {\n                \$type = TypeCombiner::readdShapes(\$type, \$codebase);\n                return;");
    rep($combiner, '    public static function writeItemOfEachShape(', '    public static function readdShapes(TKeyedArray $array, Codebase $codebase): TKeyedArray
    {
        $shapes = [];
        foreach ($array->getDisjointShapes() as $shape) {
            $shapes = self::addDisjointShape($shapes, $shape, $codebase) ?? [];
        }
        return $array->setDisjointShapes($shapes);
    }

    public static function writeItemOfEachShape(');
}
echo "variant $variant\n";
if ($variant === 'dump') {
    rep($assign, "            if (\$written_type !== null) {\n", "            if (\$written_type !== null) {\n                \\ShapeWritesDump::add(\$type, \$written_type, \$key_values[0]->value, \$current_type, \$codebase);\n");
    rep($assign, "namespace Psalm\\Internal\\Analyzer\\Statements\\Expression\\Assignment;\n", "namespace Psalm\\Internal\\Analyzer\\Statements\\Expression\\Assignment;\n\nrequire_once " . var_export(str_replace('\\', '/', __DIR__) . '/dump.php', true) . ";\n");
}
if (str_ends_with($variant, 'nodes') && !str_contains($variant, 'obj')) {
    // the order of the data-flow nodes says nothing
    rep("$root/src/Psalm/Type/UnionTrait.php", '            || ($this->getNonDefaultProperties() === $other->getNonDefaultProperties()
', '            || (count($this->parent_nodes) === count($other->parent_nodes)
                && array_diff_key($this->parent_nodes, $other->parent_nodes) === []
                && [\'parent_nodes\' => []] + $this->getNonDefaultProperties()
                    === [\'parent_nodes\' => []] + $other->getNonDefaultProperties()
');
    rep("$root/src/Psalm/Type/UnionTrait.php", '    public function isSameAs(self $other): bool
    {
', '    public function isSameAs(self $other): bool
    {
        // variant
');
}
if ($variant === 'head-order') {
    // the keys come in the order of the shapes, as combining them gives
    rep($combiner, "        \$written_shapes = [];\n        foreach (\$array->getDisjointShapes() as \$shape) {\n            if (!isset(", "        \$written_shapes = [];\n        \$ordered = [];\n        foreach (\$array->getDisjointShapes() as \$shape) {\n            \$ordered += \$shape->properties;\n            if (!isset(");
    rep($combiner, "        \$properties = \$array->properties;\n        \$properties[\$key] = \$item_type;\n        \$written_array", "        \$properties = array_replace(\$ordered, \$array->properties);\n        \$properties[\$key] = \$item_type;\n        \$written_array");
}
if (str_starts_with($variant, 'mix-')) {
    // parts of what combining the written shapes gives, in place of what the write gives
    $body = [
        'mix-all' => '$written_type = $combined;',
        'mix-properties' => '$written_type = $written_type->setProperties($combined->properties)->setDisjointShapes($written_type->disjoint_shapes ?? []);',
        'mix-shapes' => '$written_type = $written_type->setDisjointShapes($combined->disjoint_shapes ?? []);',
        'mix-one' => 'if ($combined->disjoint_shapes === null) { $written_type = $combined; }',
        'mix-several' => 'if ($combined->disjoint_shapes !== null) { $written_type = $combined; }',
    ][$variant];
    rep($assign, "            if (\$written_type !== null) {\n                return [", '            if ($written_type !== null) {
                $s = [];
                foreach ($type->disjoint_shapes as $q) {
                    $p = $q->properties;
                    $p[$key_values[0]->value] = $current_type->setPossiblyUndefined(false);
                    $s[] = $q->setProperties($p);
                }
                $combined = TypeCombiner::combine($s, $codebase)->getSingleAtomic();
                ' . $body . '
                return [');
}
if (str_starts_with($variant, 'part-')) {
    // the values or the order of the keys that combining the written shapes gives, not both
    $body = [
        'part-order' => 'array_replace($combined->properties, $written_type->properties)',
        'part-values' => 'array_replace($written_type->properties, $combined->properties)',
    ][$variant];
    rep($assign, "            if (\$written_type !== null) {\n                return [", '            if ($written_type !== null) {
                $s = [];
                foreach ($type->disjoint_shapes as $q) {
                    $p = $q->properties;
                    $p[$key_values[0]->value] = $current_type->setPossiblyUndefined(false);
                    $s[] = $q->setProperties($p);
                }
                $combined = TypeCombiner::combine($s, $codebase)->getSingleAtomic();
                $written_type = $written_type->setProperties(' . $body . ')->setDisjointShapes($written_type->disjoint_shapes ?? []);
                return [');
}
if (str_ends_with($variant, '-count')) {
    $type = "$root/src/Psalm/Type.php";
    rep($type, "namespace Psalm;\n", "namespace Psalm;\n\nrequire_once " . var_export(str_replace('\\', '/', __DIR__) . '/count.php', true) . ";\n");
    rep($type, "            \$combined_type = new Union(array_replace(\$type_1->getAtomicTypes(), \$type_2->getAtomicTypes()));\n", "            \\CombinationCount::add('same types', \$type_1, \$type_2);\n            \$combined_type = new Union(array_replace(\$type_1->getAtomicTypes(), \$type_2->getAtomicTypes()));\n");
    rep($type, "        } else {\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1", "        } else {\n            \\CombinationCount::add('combiner', \$type_1, \$type_2);\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1");
}
if (str_ends_with($variant, '-why')) {
    $type = "$root/src/Psalm/Type.php";
    rep($type, "namespace Psalm;\n", "namespace Psalm;\n\nrequire_once " . var_export(str_replace('\\', '/', __DIR__) . '/why.php', true) . ";\n");
    rep($type, "        } else {\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1", "        } else {\n            \\WhyCombined::add(\$type_1, \$type_2, \$overwrite_empty_array, \$allow_mixed_union, \$literal_limit);\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1");
}
if (str_contains($variant, 'obj')) {
    // objects, ranges and array-key are compared by what they hold too
    rep("$root/src/Psalm/Type/Atomic.php", '        return $this::class === TInt::class
            || $this::class === TFloat::class
            || $this::class === TBool::class
            || $this::class === TTrue::class', '        if ($this::class === TGenericObject::class || $this::class === TNamedObject::class
            || $this::class === TArrayKey::class || $this::class === TIntRange::class
        ) {
            $b = get_object_vars($other);
            foreach (get_object_vars($this) as $k => $x) {
                $y = $b[$k];
                if ($x === $y || $k === \'checked\' || $k === \'text\' || str_starts_with($k, \'offset_\')) {
                    continue;
                }
                if ($k !== \'type_params\' || count($x) !== count($y)) {
                    return false;
                }
                foreach ($x as $i => $p) {
                    if (!$p->isSameAs($y[$i])) {
                        return false;
                    }
                }
            }
            return !$this instanceof TGenericObject || $this->getId() === $other->getId();
        }

        return $this::class === TInt::class
            || $this::class === TFloat::class
            || $this::class === TBool::class
            || $this::class === TTrue::class');
}
if (str_ends_with($variant, 'obj-nodes')) {
    rep("$root/src/Psalm/Type/UnionTrait.php", '            || ($this->getNonDefaultProperties() === $other->getNonDefaultProperties()
', '            || (count($this->parent_nodes) === count($other->parent_nodes)
                && array_diff_key($this->parent_nodes, $other->parent_nodes) === []
                && [\'parent_nodes\' => []] + $this->getNonDefaultProperties()
                    === [\'parent_nodes\' => []] + $other->getNonDefaultProperties()
');
}
if (str_ends_with($variant, 'kinds')) {
    $type = "$root/src/Psalm/Type.php";
    rep($type, "namespace Psalm;\n", "namespace Psalm;\n\nrequire_once " . var_export(str_replace('\\', '/', __DIR__) . '/kinds.php', true) . ";\n");
    rep($type, "        Perf\\Collector::work('type.union_combinations');\n", "        Perf\\Collector::work('type.union_combinations');\n        \\KindsCombined::\$calls++;\n");
    rep($type, "        } else {\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1", "        } else {\n            \$kind = \\KindsCombined::kind(\$type_1, \$type_2);\n            \$calls = \\KindsCombined::\$calls;\n            \$combined_type = TypeCombiner::combine(\n                array_merge(\n                    array_values(\$type_1");
    rep($type, "        if (!\$type_1->initialized || !\$type_2->initialized) {\n            \$combined_type->initialized = false;", "        if (isset(\$kind)) {\n            \\KindsCombined::add(\$kind, \$type_1, \$combined_type, \\KindsCombined::\$calls - \$calls);\n        }\n\n        if (!\$type_1->initialized || !\$type_2->initialized) {\n            \$combined_type->initialized = false;");
}

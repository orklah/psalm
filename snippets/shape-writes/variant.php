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
if (str_ends_with($variant, 'nodes')) {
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

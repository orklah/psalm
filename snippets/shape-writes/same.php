<?php
// php same.php <psalm root> <v1|v2|v3>: when two copies of a generic object are the same
[, $root, $v] = $argv;
function rep(string $f, string $a, string $b): void {
    $s = file_get_contents($f);
    if (substr_count($s, $a) !== 1) { fwrite(STDERR, "anchor not found once in $f: $a\n"); exit(1); }
    file_put_contents($f, str_replace($a, $b, $s));
}
$same_params = $v === 'v3' ? 'array_all($this->type_params, static fn(Union $p, int $i): bool => $p === $other->type_params[$i] || ($p->isSingleAtomic() && !$p->isMixed() && $p->isSameAs($other->type_params[$i])))' : '$this->type_params === $other->type_params';
rep("$root/src/Psalm/Type/Atomic/TGenericObject.php", "    #[Override]\n    public function getKey(bool \$include_extra = true): string\n", '    #[Override]
    public function isSameAs(Atomic $other): bool
    {
        return $this === $other
            || ($other instanceof self
                && count($this->type_params) === count($other->type_params)
                && $this->value === $other->value
                && $this->is_static === $other->is_static
                && $this->is_static_resolved === $other->is_static_resolved
                && !$this->definite_class && !$other->definite_class
                && !$this->from_mixed && !$other->from_mixed
                && !$this->remapped_params && !$other->remapped_params
                && $this->imported_constant === null && $other->imported_constant === null
                && $this->from_docblock === $other->from_docblock
                && $this->from_type_variable === $other->from_type_variable
                && $this->extra_types === $other->extra_types
                && $this->projections === $other->projections
                && ' . str_replace('array_all', '\\array_all', $same_params) . ');
    }

    #[Override]
    public function getKey(bool $include_extra = true): string
');
$guard = $v === 'v1' ? 'count($this->types) > 1'
    : '\\array_any($this->types, static fn(Atomic $t): bool => $t !== $type && ($t instanceof TNamedObject || $t->from_docblock !== $type->from_docblock))';
rep("$root/src/Psalm/Type/UnionTrait.php", "            if (\$other_type === null || !\$type->isSameAs(\$other_type)) {", "            if (\$other_type === null || !\$type->isSameAs(\$other_type)
                || (\$type !== \$other_type && \$type instanceof \\Psalm\\Type\\Atomic\\TGenericObject && $guard)
            ) {");
if ($v === 'v3') {
    rep("$root/src/Psalm/Type.php", "array_key_first(\$type_1->getAtomicTypes()) === 'array' || ", "array_key_first(\$type_1->getAtomicTypes()) === 'array' || \$type_1->getAtomicTypes()[array_key_first(\$type_1->getAtomicTypes())] instanceof \\Psalm\\Type\\Atomic\\TGenericObject || ");
}

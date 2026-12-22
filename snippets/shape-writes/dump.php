<?php
// Compares what a write gives with what combining the written shapes gives
final class ShapeWritesDump
{
    private static array $counts = [];
    private static array $examples = [];

    private static function count(string $what): void { self::$counts[$what] = (self::$counts[$what] ?? 0) + 1; }

    public static function add(object $before, object $after, int|string $key, object $item, object $codebase): void
    {
        if (self::$counts === []) { register_shutdown_function(self::write(...)); }
        $shapes = [];
        foreach ($before->disjoint_shapes as $shape) {
            $properties = $shape->properties;
            $properties[$key] = $item->setPossiblyUndefined(false);
            $shapes[] = $shape->setProperties($properties);
        }
        $combined = \Psalm\Internal\Type\TypeCombiner::combine($shapes, $codebase)->getSingleAtomic();
        self::count('writes of ' . count($shapes) . ' shapes, ' . count($after->getDisjointShapes()) . ' after, combined ' . count($combined->getDisjointShapes()));
        self::diff($combined, $after, "key $key:");
    }

    private static function diff(object $a, object $b, string $path): void
    {
        if ($a->getId() === $b->getId()) { return; }
        if ($a::class !== $b::class) { self::count("$path class"); return; }
        if (!$a instanceof \Psalm\Type\Atomic\TKeyedArray) { self::count("$path atomic {$a->getId()} / {$b->getId()}"); return; }
        $deeper = false;
        foreach ($a->properties as $k => $p) {
            $q = $b->properties[$k] ?? null;
            if ($q === null) { self::count("$path.$k missing"); continue; }
            if ($p->getId() === $q->getId()) { continue; }
            $deeper = true;
            foreach ($p->getAtomicTypes() as $n => $t) {
                $u = $q->getAtomicTypes()[$n] ?? null;
                if ($u === null) { self::count("$path.$k no $n"); continue; }
                self::diff($t, $u, "$path.$k");
            }
            if ($p->possibly_undefined !== $q->possibly_undefined) { self::count("$path.$k undefined"); }
        }
        $sa = array_map(fn($s) => $s->getId(), $a->disjoint_shapes ?? []);
        $sb = array_map(fn($s) => $s->getId(), $b->disjoint_shapes ?? []);
        sort($sa); sort($sb);
        if ($sa !== $sb) {
            self::count("$path shapes " . count($sa) . ' / ' . count($sb));
            if (count(self::$examples) < 6 && !isset(self::$examples[$path])) {
                self::$examples[$path] = [array_map(fn($s) => substr($s, 0, 1200), $sa), array_map(fn($s) => substr($s, 0, 1200), $sb)];
            }
        }
    }

    public static function write(): void
    {
        arsort(self::$counts);
        file_put_contents((string) getenv('SW_DUMP'), json_encode([array_slice(self::$counts, 0, 80), self::$examples], JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}

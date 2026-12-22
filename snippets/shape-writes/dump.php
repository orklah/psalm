<?php
// Compares what a write gives with what combining the written shapes gives, flags and order included
final class ShapeWritesDump
{
    private static array $counts = [];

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
        self::count('writes, same ' . (int) $combined->isSameAs($after));
        self::diff($combined, $after, '');
    }

    private static function diff(mixed $a, mixed $b, string $path): void
    {
        if ($a === $b) { return; }
        if ($a instanceof \Psalm\Internal\DataFlow\DataFlowNode) { return; }
        if (is_object($a) && is_object($b)) {
            if ($a::class !== $b::class) { self::count("$path class"); return; }
            foreach ((array) $a as $k => $x) {
                $k2 = substr((string) strrchr("\0" . $k, "\0"), 1);
                if (in_array($k2, ['id', 'exact_id', 'checked', 'offset_start', 'offset_end', 'text'], true)) { continue; }
                self::diff($x, ((array) $b)[$k] ?? null, "$path.$k2");
            }
            return;
        }
        if (is_array($a) && is_array($b)) {
            if (str_ends_with($path, 'parent_nodes')) {
                if (array_diff_key($a, $b)) { self::count("$path lost"); }
                if (array_diff_key($b, $a)) { self::count("$path more"); }
                return;
            }
            if (array_keys($a) !== array_keys($b)) { self::count("$path keys " . (count($a) === count($b) ? 'order' : count($a) . '/' . count($b))); }
            foreach ($a as $k => $x) { if (array_key_exists($k, $b)) { self::diff($x, $b[$k], "$path"); } }
            return;
        }
        self::count("$path " . json_encode($a) . ' / ' . (is_scalar($b) || $b === null || $b === [] ? json_encode($b) : gettype($b)));
    }

    public static function write(): void
    {
        arsort(self::$counts);
        file_put_contents((string) getenv('SW_DUMP'), json_encode(array_slice(self::$counts, 0, 120), JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}

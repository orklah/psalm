<?php
// Counts the calls to Type::combineUnions() by what became of them and by the code that asked for them
final class CombinationCount
{
    private static array $outcomes = [];
    private static array $callers = [];
    private static array $pairs = [];
    private static int $repeated = 0;

    public static function add(string $outcome, object $a, object $b): void
    {
        if (self::$outcomes === []) { register_shutdown_function(self::write(...)); }
        self::$outcomes[$outcome] = (self::$outcomes[$outcome] ?? 0) + 1;
        if ($outcome !== 'combiner') { return; }
        $names = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $class = substr((string) strrchr('\\' . ($frame['class'] ?? ''), '\\'), 1);
            $name = $class . '::' . $frame['function'];
            if ($class === 'CombinationCount' || in_array($frame['function'], ['combineUnions', 'combineUnionTypes', 'combineArrayWithWrite', 'combineValues', 'combineObjectlikeEntry', 'scrapeTypeProperties', 'combineRelated', 'combine', 'combineAtomicTypes'], true) || end($names) === $name) { continue; }
            $names[] = $name;
            if (count($names) === 3) { break; }
        }
        $key = implode(' < ', $names);
        self::$callers[$key] = (self::$callers[$key] ?? 0) + 1;
        $pair = md5($a->getId() . '|' . $b->getId());
        if (isset(self::$pairs[$pair])) { self::$repeated++; }
        self::$pairs[$pair] = true;
        if ($a->getId() === $b->getId()) { self::$outcomes['combiner, same id'] = (self::$outcomes['combiner, same id'] ?? 0) + 1; }
    }

    public static function write(): void
    {
        arsort(self::$callers);
        $out = json_encode(self::$outcomes) . ' repeated ids ' . self::$repeated . "\n";
        foreach (array_slice(self::$callers, 0, 22) as $k => $n) { $out .= "$n $k\n"; }
        file_put_contents((string) getenv('CC_OUT'), $out);
    }
}

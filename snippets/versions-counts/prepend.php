<?php

// Counters that patch.php calls from a throwaway copy of Psalm; written to $COUNTS_OUT at the end
final class PsalmCounts
{
    /** @var array<string, int> */
    public static array $n = [];
    /** @var array<int, true> */
    public static array $expressions = [];
    /** @var array<string, int> */
    public static array $per_file = [];
    /** @var array<string, int> */
    public static array $per_function = [];

    public static function expression(object $analyzer, object $stmt): void
    {
        $file = $analyzer->getFilePath();
        $start = (int) $stmt->getAttribute('startFilePos', 0);
        $end = (int) $stmt->getAttribute('endFilePos', 0);
        self::$expressions[(crc32($file) << 31) ^ ($start << 11) ^ (($end - $start) & 2047)] = true;
        self::$per_file[$file] = (self::$per_file[$file] ?? 0) + 1;
    }

    public static function functionLike(object $function, object $source): void
    {
        $id = $source->getFilePath() . ':' . $function->getStartLine();
        self::$per_function[$id] = (self::$per_function[$id] ?? 0) + 1;
    }

    public static function dump(string $path): void
    {
        $n = self::$n;
        $n['expressions'] = array_sum(self::$per_file);
        $n['distinct expressions'] = count(self::$expressions);
        $n['function bodies'] = array_sum(self::$per_function);
        $n['distinct function bodies'] = count(self::$per_function);
        file_put_contents($path, json_encode([
            'totals' => $n,
            'files' => self::$per_file,
            'functions' => self::$per_function,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
register_shutdown_function(static function (): void {
    $path = getenv('COUNTS_OUT');
    if ($path !== false && PsalmCounts::$per_file !== []) {
        PsalmCounts::dump($path);
    }
});

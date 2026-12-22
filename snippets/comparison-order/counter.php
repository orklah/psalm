<?php
// auto_prepend_file: exact counts of the pairs compared and of the line each comparison leaves by
final class CmpCount
{
    /** @var array<string, int> */
    public static array $n = [];

    public static function hit(string $fn, int $line, object $input, object $container): void
    {
        $key = $fn . '|' . $line . '|' . substr($input::class, strrpos($input::class, '\\') + 1)
            . '|' . substr($container::class, strrpos($container::class, '\\') + 1);
        self::$n[$key] = (self::$n[$key] ?? 0) + 1;
    }

    public static function add(string $key): void
    {
        self::$n[$key] = (self::$n[$key] ?? 0) + 1;
    }
}
register_shutdown_function(static function (): void {
    if (CmpCount::$n) {
        arsort(CmpCount::$n);
        file_put_contents(getenv('CMP_OUT') . '.' . getmypid() . '.json', json_encode(CmpCount::$n));
    }
});

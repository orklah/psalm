<?php

final class Json
{
    /** @param array<string, mixed> $data */
    public static function encode(array $data): string
    {
        return (string) json_encode(self::scrub($data));
    }

    private static function scrub(mixed $data): mixed
    {
        if (is_array($data)) {
            return array_map(self::scrub(...), $data);
        }

        return is_string($data) ? strtoupper($data) : $data;
    }

    private static function declaredMixed(mixed $value): string
    {
        return get_debug_type($value);
    }

    private static function undeclared($value): string
    {
        return get_debug_type($value);
    }

    private static function objects($value): string
    {
        return get_debug_type($value);
    }

    public static function run(): void
    {
        echo self::declaredMixed(1), self::undeclared(1);
        echo self::objects(new stdClass()), self::objects((object) ['a' => 1]);
    }
}

echo Json::encode(['a' => 'b']);
Json::run();

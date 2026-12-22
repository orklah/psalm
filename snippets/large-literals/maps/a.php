<?php
final class Region
{
    /** @var int[] */
    public const BY_CODE = ["aa" => 1, "bb" => 2, "cc" => 3, "dd" => 4, "ee" => 5, "ff" => 6, "gg" => 7, "hh" => 8, "ii" => 9, "jj" => 10, "kk" => 11];
    public const NAMES = [1 => "one", 2 => "two", 3 => "three", 4 => "four", 5 => "five", 6 => "six", 7 => "seven", 8 => "eight", 9 => "nine", 10 => "ten"];
    /** @var int[] */
    public const IDS = ["one" => 1, "two" => 2, "three" => 3, "four" => 4, "five" => 5, "six" => 6, "seven" => 7];

    public static function find(string $code): ?int
    {
        if (array_key_exists($code, self::BY_CODE)
            && array_key_exists(self::BY_CODE[$code], self::NAMES)
            && array_key_exists(self::NAMES[self::BY_CODE[$code]], self::IDS)
        ) {
            return self::IDS[self::NAMES[self::BY_CODE[$code]]];
        }
        return null;
    }
}

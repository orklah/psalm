<?php

class ParentException extends Exception {}
final class ChildException extends ParentException {}

final class T
{
    private static function thrower(int $i): void
    {
        if ($i === 1) {
            throw new ChildException();
        }

        throw new ParentException();
    }

    public static function caller(int $i): void
    {
        self::thrower($i);
    }
}

try {
    T::caller(2);
} catch (Exception) {
}

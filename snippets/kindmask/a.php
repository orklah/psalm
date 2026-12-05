<?php
final class TypeKind
{
    public const NULL = 1;
    public const FALSE = 2;
    public const TRUE = 4;
    public const INT = 8;
    public const FLOAT = 16;
    public const STRING = 32;
    public const ARRAY = 64;
    public const OBJECT = 128;
    public const RESOURCE = 256;
    public const BOOL = self::FALSE | self::TRUE;
    public const ALL = self::NULL | self::BOOL | self::INT | self::FLOAT | self::STRING | self::ARRAY | self::OBJECT | self::RESOURCE;
}

interface Type
{
    /** @return int-mask-of<TypeKind::*> */
    public function getKindMask(): int;
}

/** @param list<Type> $types */
function f(array $types): int
{
    $kindMask = 0;
    foreach ($types as $type) {
        $memberKindMask = $type->getKindMask();
        if ($memberKindMask === 0) {
            $memberKindMask = TypeKind::ALL;
        }
        $kindMask |= $memberKindMask;
    }
    return $kindMask;
}

<?php

/** @param array<string, string> $map */
function issetThenRead(array $map, string $name): string
{
    if (isset($map[$key = strtolower($name)]) && strlen($map[$key]) > 2) {
        return 'a';
    }

    return 'b';
}

/** @param array<string, string> $map */
function issetThenReadInTheBody(array $map, string $name): string
{
    if (isset($map[$key = strtolower($name)])) {
        return $map[$key];
    }

    return 'b';
}

/** @param list<string> $names */
function assignedInTheConditionOfALoop(array $names, bool $list): int
{
    $total = 0;
    foreach ($names as $name) {
        if ($list && ($length = strlen($name)) !== 3 && $length < 10) {
            $total++;
        }
    }

    return $total;
}

function andThenRead(bool $list, string $name): int
{
    if ($list && ($length = strlen($name)) !== 3 && $length < 10) {
        return 1;
    }

    return 0;
}

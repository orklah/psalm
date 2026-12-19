<?php

final class Node
{
    public ?Node $previous = null;
    public string $label = '';
}

/** @return list<string> */
function trace(Node $source): array
{
    $out = [];
    do {
        /** @var Node $source */
        $previous = $source->previous;
        $out[] = $source->label;
        $source = $previous;
    } while ($previous);

    return $out;
}

class A {}
class B extends A {}

function takesB(B $b): void
{
    echo get_class($b);
}

/** @param list<int> $list */
function inForeach(array $list, A $a): void
{
    foreach ($list as $_) {
        /** @var B $a */
        takesB($a);
    }
}

<?php

// Known numbers of objects, to check what the probes count: 1000 new, 2000 clones, 3000 unserialized
final class CountKnownNew
{
}

final class CountKnownClone
{
}

final class CountKnownUnserialize
{
}

for ($i = 0; $i < 1_000; $i++) {
    new CountKnownNew();
}
$object = new CountKnownClone();
for ($i = 0; $i < 2_000; $i++) {
    $copy = clone $object;
}
$serialized = serialize(new CountKnownUnserialize());
for ($i = 0; $i < 3_000; $i++) {
    unserialize($serialized);
}

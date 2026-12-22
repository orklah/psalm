<?php

// remove.php <Type.php>: disables the containment block of Type::intersectUnions()

$code = file_get_contents($argv[1]);
$code = str_replace("the narrowest type\n            if (!\$intersection_performed) {\n", "the narrowest type\n            if (false) {\n", $code, $count);

if ($count !== 1) {
    fwrite(STDERR, "anchor not found once\n");
    exit(1);
}

file_put_contents($argv[1], $code);

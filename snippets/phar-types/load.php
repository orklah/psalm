<?php

// Loads every class of src/Psalm of a checkout: an override made incompatible is a fatal error.
[, $root] = $argv;
$root = realpath($root);
require "$root/vendor/autoload.php";
$n = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src/Psalm", FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $class = str_replace('/', '\\', substr($file->getPathname(), strlen("$root/src/"), -4));
    if (class_exists($class) || interface_exists($class) || trait_exists($class) || enum_exists($class)) {
        $n++;
    }
}
echo "RESULT loaded $n class-likes\n";

<?php

// php patch.php <psalm checkout>: counts the calls of the methods looking up a class storage (see prepend.php)
$src = $argv[1] . '/src/Psalm/Internal/';
foreach ([
    ['Provider/ClassLikeStorageProvider.php', 'get'],
    ['Codebase/ClassLikes.php', 'getUnAliasedName'],
    ['Codebase/ClassLikes.php', 'getStorageFor'],
    ['Codebase/Methods.php', 'getDeclaringMethodId'],
    ['Codebase/Methods.php', 'getAppearingMethodId'],
    ['Codebase/Methods.php', 'getStorage'],
] as [$file, $method]) {
    $php = file_get_contents($src . $file);
    $php = preg_replace_callback(
        '/function ' . $method . '\([^{]*\{\n/',
        static fn(array $m): string => $m[0] . "        \\StorageCalls::\$n['$method']++;\n",
        $php,
        1,
        $count,
    );
    if ($count !== 1) {
        fwrite(STDERR, "$file: $method() not found\n");
        exit(1);
    }
    file_put_contents($src . $file, $php);
}

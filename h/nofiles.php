<?php
// php nofiles.php static <vendor dir>: the files of the "files" autoload are no longer run when the autoloader starts (Psalm still reads their list).
// php nofiles.php json: keeps in composer.json only the project's own classes, in directories that exist.
if ($argv[1] === 'static') {
    $f = "$argv[2]/composer/autoload_static.php"; $s = preg_replace('~public static \$files = array \(.*?\n    \);~s', 'public static $files = array ();', file_get_contents($f), 1, $n);
    if ($n !== 1) exit(1);
    file_put_contents($f, $s); exit;
}
$j = json_decode(file_get_contents('composer.json'), true); unset($j['require'], $j['require-dev'], $j['repositories'], $j['autoload-dev'], $j['autoload']['files'], $j['config']['platform']);
if (!preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]|-{1,2})?[a-z0-9]+)*$~', $j['name'] ?? '')) $j['name'] = 'l6/project';
$ok = fn($d) => str_contains($d, '*') || file_exists($d === '' ? '.' : $d);
if (isset($j['autoload']['classmap'])) $j['autoload']['classmap'] = array_values(array_filter($j['autoload']['classmap'], $ok));
foreach ($j as $k => $v) if ($v === []) unset($j[$k]);
$j['autoload'] = (object) ($j['autoload'] ?? []);
file_put_contents('composer.json', json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

<?php
// php appends.php <psalm directory>: `$x->name[k] = v;` can't go through __get(), so the plugins write the whole array
require $argv[1] . '/vendor/autoload.php';
$names = implode('|', array_keys(array_filter(Psalm\Storage\PackedPropertiesMap::FUNCTION_LIKE, 'is_array')));
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1] . '/vendor/psalm', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') continue;
    $code = file_get_contents($file);
    $new = preg_replace_callback('~^(\s*)(\$\w+(?:->\w+|\[[^]\n]*\])*->(?:' . $names . '))\[([^]\n]*)\] = ([^\n]+);(\r?)$~m', fn(array $m) => $m[1] . $m[2] . ' = '
        . ($m[3] === '' ? "[...$m[2], $m[4]]" : "\\array_replace($m[2], [$m[3] => $m[4]])") . ";$m[5]", $code, -1, $count);
    if ($count) { echo "$count $file\n"; file_put_contents($file, $new); }
}

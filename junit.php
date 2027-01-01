<?php
// php junit.php <out> <id> <psalter exit> <dir>: the tests that passed twice before psalter and fail after it
[, $out, $id, $exit, $dir] = $argv; ini_set('memory_limit', '-1');
$read = static function (string $f): array {
    if (!is_file($f) || !filesize($f)) return [];
    $r = []; $x = new XMLReader(); $x->open($f, null, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_PARSEHUGE);
    while (@$x->read()) if ($x->nodeType === XMLReader::ELEMENT && $x->name === 'testcase') {
        $k = ($x->getAttribute('class') ?? $x->getAttribute('file')) . '::' . $x->getAttribute('name');
        $e = @simplexml_load_string($x->readOuterXml()) ?: null; $m = null;
        foreach (['error', 'failure'] as $t) if ($e !== null && isset($e->$t)) $m = $e->$t['type'] . ': ' . $e->$t;
        $r[$k] = $m ?? ($e !== null && isset($e->skipped) ? 'skipped' : true);
    }
    return $r;
};
$b = $read("$out/t-before.xml"); $c = $read("$out/t-before2.xml"); $a = $read("$out/t-after.xml");
$ok = array_keys(array_filter($b, static fn($v, $k) => $v === true && ($c[$k] ?? null) === true, ARRAY_FILTER_USE_BOTH));
$bad = []; $gone = 0;
foreach ($ok as $k) if (!isset($a[$k])) $gone++; elseif ($a[$k] !== true) $bad[$k] = substr(str_replace($dir . '/', '', $a[$k]), 0, 1500);
$n = count($ok);
file_put_contents("$out/t-status.json", json_encode(['before' => count($b), 'ok' => $n, 'after' => count($a), 'gone' => $gone, 'failed' => count($bad), 'psalter' => (int) $exit], JSON_INVALID_UTF8_SUBSTITUTE));
file_put_contents("$out/t-failed.json", json_encode(array_slice($bad, 0, 400), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
echo "$id: $n tests pass before, ", count($bad), " fail after, $gone missing after\n";

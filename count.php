<?php // php count.php <issues.tsv> <issue as JSON>: how many times the issue is reported in the file, whatever the line
$i = json_decode($argv[2], true); $n = 0;
foreach (file($argv[1], FILE_IGNORE_NEW_LINES) as $l) {
    $c = explode("\t", $l);
    if ($c[0] === $i['type'] && preg_replace('~:\d+:\d+$~', '', $c[2]) === $i['file'] && $c[3] === $i['message']) $n++;
}
echo $n;

<?php // places.php <report.json>: distinct places (type, file, line, column), sorted; the count of issues on stderr
ini_set('memory_limit','-1');$r=json_decode(file_get_contents($argv[1]),true);$p=[];
foreach($r as $i)$p["{$i['type']} {$i['file_name']}:{$i['line_from']}:{$i['column_from']}"]=1;
ksort($p);echo implode("\n",array_keys($p)),"\n";fwrite(STDERR,count($r).' issues, '.count($p)." places\n");

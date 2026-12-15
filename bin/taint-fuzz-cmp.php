<?php
function l($m){$o=[];foreach(file(getenv('TEMP')."/o-$m",FILE_IGNORE_NEW_LINES) as $x){$p=explode(' ',$x,4);$o[(int)$p[0]]=[explode(',',$p[3]),$p[2]];}ksort($o);return $o;}
$r=l('ref');$n=0;$t0=$t1=0;
foreach(['base','one','pred','leave'] as $m){$b=l($m);$c=0;foreach($r as $k=>[$i,$z]){if(!isset($b[$k]))continue;$n++;if($m==='base'){$t0+=$b[$k][1];$t1+=$z;}$lost=array_diff($b[$k][0],$i);$add=array_diff($i,$b[$k][0]);if($lost||$add){$c++;echo "$m vs ref seed $k: only $m: ",implode(',',$lost)," | only ref: ",implode(',',$add),"\n";}}echo "$m: $c seeds differ of ",count(array_intersect_key($r,$b)),"\n";}
echo "issue lines base $t0 ref $t1\n";
foreach(['base','one','ref'] as $m){$t=0;foreach(file(getenv('TEMP')."/o-$m-states") as $l)$t+=(int)explode(' ',$l)[1];$x[$m]=$t;}echo "states base $x[base] one $x[one] ref $x[ref]\n";

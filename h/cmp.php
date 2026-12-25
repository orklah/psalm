<?php
// compares the issues of two reports as multisets, then the traces of those left field by field
ini_set('memory_limit','-1');
$l=[];foreach([1,2] as $s){$l[$s]=[];foreach(json_decode(str_replace("\\/fix\\/stubs\\/","\\/base\\/stubs\\/",file_get_contents($argv[$s])),true) as $i){$k=json_encode($i);$l[$s][$k]=($l[$s][$k]??0)+1;}}
$g=[];foreach([1,2] as $s){$n=0;foreach($l[$s] as $k=>$c){$d=$c-($l[3-$s][$k]??0);if($d>0){$n+=$d;$i=json_decode($k,true);$t=$i['taint_trace']??null;unset($i['taint_trace']);$g[json_encode($i)][$s][]=$t;}}echo "only in side $s: $n\n";}
$one=0;$fields=[];$len=[];$samples=0;
foreach($g as $k=>$x){if(!isset($x[1],$x[2])){$one++;if($one<6)echo 'ONE SIDE ',isset($x[1])?'base ':'fix ',substr($k,0,400),"\n";continue;}
 $a=$x[1][0];$b=$x[2][0];$d=count($b)-count($a);$len[$d]=($len[$d]??0)+1;$diff=[];
 foreach($a as $j=>$n)foreach($n as $f=>$v)if(($b[$j][$f]??null)!==$v){$fields[$f]=($fields[$f]??0)+1;$diff[]="$j.$f: ".substr(json_encode($v),0,150).' => '.substr(json_encode($b[$j][$f]??null),0,150);}
 if($diff&&$samples++<8)echo "SAMPLE ",substr($k,0,250),"\n  ",implode("\n  ",array_slice($diff,0,8)),"\n";}
echo 'issues but their trace on one side only: ',$one,"\nlength differences: ",json_encode($len),"\nfields: ",json_encode($fields),"\n";

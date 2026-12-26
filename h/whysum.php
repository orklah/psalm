<?php // whysum.php <files...>: time spent in bodies analysed for an includer, by reason and by body
$r=$b=[];$T=0;foreach(array_slice($argv,1) as $f)foreach(file($f,FILE_IGNORE_NEW_LINES) as $l){$c=explode("\t",$l);if(count($c)<4)continue;[$id,$why,$n,$t]=$c;$T+=$t;
$k=preg_match('~^(\[has include\] )?(\S+(?: constant)?)(?: (\S+))?~',$why,$m)?($m[1].$m[2].' '.($m[3]??'')):$why;foreach([[&$r,$k],[&$b,$id]] as [&$a,$x]){$a[$x][0]=($a[$x][0]??0)+$n;$a[$x][1]=($a[$x][1]??0)+$t;$a[$x][2]=$why;}unset($a);}
echo "total ",round($T)," s\n";foreach(['reason'=>$r,'body'=>$b] as $n=>$a){uasort($a,fn($x,$y)=>$y[1]<=>$x[1]);echo "-- by $n\n";foreach(array_slice($a,0,30,true) as $k=>$v)printf("%8.1f s %6d  %s | %s\n",$v[1],$v[0],substr($k,-130),substr($v[2],0,330));}

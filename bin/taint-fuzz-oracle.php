<?php
// really runs each fuzz program, calling its functions in random orders: what echoes a tainted string is a true positive
error_reporting(0); ini_set('memory_limit','1500M');
$T=getenv('TEMP'); $src=file_get_contents("$T/../Temp/ftest.php");
$tp=[];
foreach(glob("$T/fz/*.php") as $f){ $seed=(int)basename($f,'.php'); $code=substr(file_get_contents($f),5);
 $code="namespace S$seed;\n".str_replace("function secret(): string { return ''; }","function secret(): string { return 'SECRETX'; }",$code);
 $_GET=['a'=>'INPUTX']; eval($code); $lines=explode("\n",substr(file_get_contents($f),0)); $fn=['late'=>0]; foreach($lines as $n=>$l) if(preg_match('/^function (f\d+)\(/',$l,$m)) $fn[$m[1]]=$n+2;
 $names=array_keys($fn); mt_srand(1); $found=[];
 for($r=0;$r<400;$r++){ $cls="S$seed\\B"; $b=new $cls; for($s=0;$s<25;$s++){ $n=$names[mt_rand(0,count($names)-1)]; if($s===0&&$r%2)$n='late'; ob_start(); try{("S$seed\\$n")($b);}catch(\Throwable){} $o=ob_get_clean(); if(str_contains($o,'INPUTX'))$found[$fn[$n].'TaintedHtml']=1; if(str_contains($o,'SECRETX'))$found[$fn[$n].'TaintedUserSecret']=1; } }
 $tp[$seed]=$found; }
function l($m){$o=[];foreach(file(getenv('TEMP')."/o-$m",FILE_IGNORE_NEW_LINES) as $x){$p=explode(' ',$x,4);$o[(int)$p[0]]=array_flip(explode(',',$p[3]));}return $o;}
foreach(array_slice($argv,1) as $m){ $i=l($m); $t=$miss=$fp=0; $ex=[]; foreach($i as $s=>$set){ if(!isset($tp[$s]))continue; $set=array_filter($set,fn($k)=>preg_match('/Tainted(Html|UserSecret)$/',$k),ARRAY_FILTER_USE_KEY); $x=array_diff_key($tp[$s],$set); $t+=count($tp[$s]); $miss+=count($x); $fp+=count(array_diff_key($set,$tp[$s])); foreach($x as $k=>$_)$ex[]="$s:$k"; } echo "$m: ",count($i)," programs, $t true positives, missed $miss ",implode(' ',array_slice($ex,0,8)),", not reproduced by running $fp\n"; }

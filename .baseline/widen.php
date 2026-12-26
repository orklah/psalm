<?php
// Adds to the purity annotation of the enclosing method what Psalm says it needs. widen.php issues.json baseline.json log
require 'vendor/autoload.php';
use PhpParser\Node\Stmt; 
$BITS=['read-props','write-this-props','write-props','write-refs','read-globals','write-globals','io','time'];
$alias=['pure'=>[],'mutation-free'=>['read-props'],'external-mutation-free'=>['read-props','write-this-props','write-refs'],'immutable'=>['read-props']];
[$_,$json,$base,$log]=$argv; $issues=json_decode(file_get_contents($json),true);
$known=[]; foreach(json_decode(file_get_contents($base),true) as $j)$known[$j['file_name'].'|'.$j['type'].'|'.$j['selected_text']]=1;
$parser=(new PhpParser\ParserFactory)->createForHostVersion(); $todo=[]; $lines=[];
foreach($issues as $j){ if(!preg_match('/^(Impure|ImmutableDependency)/',$j['type']))continue; $f=str_replace('\\','/',$j['file_name']); $m=$j['message'];
 if(preg_match('~^src/Psalm/(Type/|Type\.php|Storage/)~',$f)){$lines[]="SKIP-TYPE $f:{$j['line_from']} {$j['type']} $m";continue;}
 if(str_contains($m,'containing class allows fewer')){$need=null;}
 elseif(preg_match('/(?:requires|needs) ([a-z|-]+)$/',$m,$x)){ if($x[1]==='impure'){$lines[]="SKIP-IMPURE $f:{$j['line_from']} $m";continue;} $need=explode('|',$x[1]); }
 else {$lines[]="SKIP-MSG $f:{$j['line_from']} {$j['type']} $m";continue;}
 $todo[$f][]=[$j['line_from'],$need,$j['type'],$m]; }
$changed=0;
foreach($todo as $f=>$l){ $code=file_get_contents($f); $ast=$parser->parse($code); $finder=new PhpParser\NodeFinder; $rep=[];
 $methods=$finder->find($ast,fn($n)=>$n instanceof Stmt\ClassMethod||$n instanceof Stmt\Function_);
 foreach($l as [$line,$need,$type,$msg]){ $target=null;
  if($need===null||$type==='ImmutableDependency'&&!str_contains($msg,'additionally requires')){ foreach($finder->findInstanceOf($ast,Stmt\ClassLike::class) as $c)if($c->getStartLine()<=$line+1&&$c->getEndLine()>=$line&&$c->getDocComment())$target=$c;
    if($target&&$need===null){foreach($methods as $mm)if($mm->getStartLine()<=$line&&$mm->getEndLine()>=$line&&$mm->getDocComment()){$need=caps($mm->getDocComment()->getText())??[];}} }
  elseif($type==='ImmutableDependency'){$lines[]="PARENT $f:$line $msg";continue;}
  else { foreach($methods as $mm)if($mm->getStartLine()<=$line&&$mm->getEndLine()>=$line)$target=$mm; }
  $doc=$target?->getDocComment(); if(!$doc||caps($rep[$doc->getStartFilePos()][2]??$doc->getText())===null||!$need){$lines[]="SKIP-NOTAG $f:$line $type $msg";continue;}
  $p=$doc->getStartFilePos(); $cur=$rep[$p][2]??$doc->getText(); $new=array_values(array_filter($BITS,fn($b)=>in_array($b,array_merge(caps($cur),$need),true)));
  $txt=preg_replace('~@psalm-(pure|mutation-free|external-mutation-free|immutable|capabilities [a-z|-]+)(?=\s)~','@psalm-capabilities '.implode('|',$new),$cur,1);
  if($txt!==$cur)$rep[$p]=[$p,strlen($doc->getText()),$txt]; }
 krsort($rep); foreach($rep as [$p,$n,$t]){$code=substr_replace($code,$t,$p,$n);$changed++;} file_put_contents($f,$code); }
function caps(string $d):?array{global $alias; if(!preg_match('~@psalm-(pure|mutation-free|external-mutation-free|immutable|capabilities ([a-z|-]+))(?=\s)~',$d,$m))return null; return $alias[$m[1]]??explode('|',$m[2]);}
file_put_contents($log,implode("\n",$lines)."\n"); $n=[];foreach($issues as $j){$n[$j['type']]=($n[$j['type']]??0)+1;} arsort($n);
echo count($issues)," issues, $changed annotations changed, ",count($lines)," not handled\n",json_encode(array_filter($n,fn($k)=>preg_match('/Impure|Immut|Mutable|Pure/',$k),ARRAY_FILTER_USE_KEY)),"\n"; exit($changed?0:9);

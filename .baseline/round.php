<?php
// round.php <base.json> <issues.json> <log> : follows the new coercion alerts of plain parameters up to their declaration
require __DIR__.'/annot.php'; ini_set('memory_limit','-1');
[$_,$base,$json,$log]=$argv; $A=new Annot; $doneF=__DIR__.'/done.json'; if(is_file($doneF))$A->done=json_decode(file_get_contents($doneF),true);
$key=fn($j)=>$j['file_name'].'|'.$j['type'].'|'.$j['selected_text'];
$b=array_count_values(array_map($key,json_decode(file_get_contents($base),true))); $i=json_decode(file_get_contents($json),true); $lines=[]; $new=0;
foreach($i as $j){ $k=$key($j); if(($b[$k]??0)>0){$b[$k]--;continue;} $new++; $f=str_replace('\\','/',$j['file_name']); $ok=false;
 if(preg_match('/^(ArgumentTypeCoercion|PropertyTypeCoercion)$/',$j['type'])&&preg_match("/expects '?(.*?)'?, +(?:but )?parent type/",$j['message'],$m)&&str_contains($m[1],'string')&&!preg_match('~^src/Psalm/Plugin/~',$f)){
  $fn=$A->enclosing($f,$j['line_from']); $t=trim($j['selected_text']);
  if(str_contains($m[1],'<'))$ok=false;
  elseif($fn&&preg_match('/^\$(\w+)$/',$t,$x))$ok=$A->param($f,$fn,$x[1],$m[1]);
  elseif(preg_match('/^\$this->(\w+)$/',$t,$x)){ $ok=$A->prop($f,$x[1],$m[1]); } }
 $lines[]=($ok?'AUTO ':'TODO ')."$f:{$j['line_from']} {$j['type']} [".substr(str_replace("\n",' ',$j['selected_text']),0,80)."] {$j['message']}"; }
$gone=array_filter($b); $n=$A->flush(); file_put_contents($doneF,json_encode($A->done)); sort($lines);
file_put_contents($log,implode("\n",$lines)."\n\n== gone ".array_sum($gone)."\n".implode("\n",array_map(fn($k,$v)=>"$v $k",array_keys($gone),$gone))."\n");
echo count($i)," issues, $new new, ",array_sum($gone)," gone, $n docblocks edited\n"; exit($n?0:9);

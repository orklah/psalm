<?php
// Type annotations written on declarations, by AST position.
require_once __DIR__ . '/../vendor/autoload.php';
use PhpParser\Node; use PhpParser\Node\Stmt; use PhpParser\Node\Expr;
final class Annot {
 public array $edits=[]; private array $ast=[]; private array $code=[]; public array $done=[];
 function code(string $f): string { return $this->code[$f] ??= file_get_contents($f); }
 function ast(string $f): array { return $this->ast[$f] ??= (new PhpParser\ParserFactory)->createForHostVersion()->parse($this->code($f)); }
 function find(string $f, callable $c): array { return (new PhpParser\NodeFinder)->find($this->ast($f),$c); }
 function method(string $f,string $name): ?Node { foreach($this->find($f,fn($n)=>($n instanceof Stmt\ClassMethod||$n instanceof Stmt\Function_)&&$n->name->name===$name) as $m) return $m; return null; }
 /** innermost named function of the line */
 function enclosing(string $f,int $line): ?Node { $r=null; foreach($this->find($f,fn($n)=>$n instanceof Stmt\ClassMethod||$n instanceof Stmt\Function_) as $m) if($m->getStartLine()<=$line&&$m->getEndLine()>=$line)$r=$m; return $r; }
 private function tag(string $f, Node $n, string $tag, string $type, ?string $var, string $key): bool {
  if(isset($this->done[$key]))return false; $this->done[$key]=1;
  $d=$n->getDocComment(); $c=$this->code($f); $line=$tag.' '.$type.($var!==null?' $'.$var:'');
  if($d===null){ $p=$n->getStartFilePos(); $ls=strrpos(substr($c,0,$p),"\n")+1; $ind=preg_match('/\G\s*/',$c,$m,0,$ls)?$m[0]:''; if(trim(substr($c,$ls,$p-$ls))!=='')return false;
   $this->edits[$f]["i$p"]['pos']=$p; $this->edits[$f]["i$p"]['ind']=$ind; $this->edits[$f]["i$p"]['lines'][]=$line; return true; }
  $p=$d->getStartFilePos(); $t=$this->edits[$f]["d$p"]['new']??$d->getText();
  $ls=strrpos(substr($c,0,$p),"\n")+1; $ind=substr($c,$ls,$p-$ls); if(trim($ind)!=='')$ind='        ';
  $re=$var!==null&&$tag==='@param'?'~@param\s+\S.*?(?=\s+(&|\.\.\.)*\$'.$var.'\b)~':'~'.$tag.'\s+(?:[^\s<{(]|<[^>]*>|\([^)]*\)|\{[^}]*\})+~';
  if(preg_match($re,$t)) { $new=preg_replace_callback($re,fn()=>$tag.' '.$type,$t,1); }
  elseif(!str_contains($t,"\n")) { $new="/**\n$ind * ".trim(substr($t,3,-2))."\n$ind * $line\n$ind */"; }
  else { $L=explode("\n",$t); $at=count($L)-1; foreach($L as $i=>$l)if($tag==='@param'&&str_contains($l,'@param')){$at=$i+1;} array_splice($L,$at,0,["$ind * $line"]); $new=implode("\n",$L); }
  $this->edits[$f]["d$p"]=['pos'=>$p,'len'=>strlen($d->getText()),'new'=>$new]; return $new!==$t; }
 static function declared(Node $param): string { $t=$param->type; if($t instanceof Node\NullableType)return $t->type instanceof Node\Identifier&&$t->type->name==='string'?'?string':''; return $t instanceof Node\Identifier&&$t->name==='string'?'string':''; }
 function param(string $f,Node $fn,string $name,string $type): bool { foreach($fn->params as $p)if($p->var->name===$name){ $k=self::declared($p); if($k==='')return false;
   $type=str_replace('|null','',$type).($k==='?string'?'|null':'');
   if($p->flags) return $this->tag($f,$p,'@var',$type,null,"$f:{$fn->name->name}:$name:$type");
   return $this->tag($f,$fn,'@param',$type,$name,"$f:{$fn->name->name}:$name:$type"); } return false; }
 function ret(string $f,string $m,string $type): bool { $n=$this->method($f,$m); if(!$n)throw new Exception("$f $m"); return $this->tag($f,$n,'@return',$type,null,"$f:$m():$type"); }
 function prop(string $f,string $name,string $type): bool { foreach($this->find($f,fn($n)=>$n instanceof Stmt\Property&&$n->props[0]->name->name===$name) as $p){ $k=self::declared($p); if($k==='')return false; return $this->tag($f,$p,'@var',str_replace('|null','',$type).($k==='?string'?'|null':''),null,"$f:prop:$name:$type"); }
  foreach($this->find($f,fn($n)=>$n instanceof Node\Param&&$n->flags&&$n->var->name===$name) as $p){ $k=self::declared($p); return $this->tag($f,$p,'@var',str_replace('|null','',$type).($k==='?string'?'|null':''),null,"$f:prop:$name:$type"); } return false; }
 function flush(): int { $n=0; foreach($this->edits as $f=>$es){ $c=$this->code($f); uasort($es,fn($a,$b)=>$b['pos']<=>$a['pos']);
   foreach($es as $e){ $n++; if(isset($e['new']))$c=substr_replace($c,$e['new'],$e['pos'],$e['len']); else $c=substr_replace($c,"/**\n".implode('',array_map(fn($l)=>$e['ind']." * $l\n",$e['lines'])).$e['ind']." */\n".$e['ind'],$e['pos'],0); }
   file_put_contents($f,$c); unset($this->code[$f],$this->ast[$f]); } $this->edits=[]; return $n; }
}

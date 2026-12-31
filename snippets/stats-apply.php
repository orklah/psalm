<?php
// php stats-apply.php <psalm dir>: time spent analysing an expression or a statement again within one analysis of its function, by caller
$d=$argv[1];
file_put_contents("$d/src/Psalm/MemoStats.php",'<?php
namespace Psalm;
final class MemoStats { public static array $n=[]; public static array $t=[]; public static ?\WeakMap $seen=null; public static bool $inside=false; public static int $total=0;
 public static function enter(object $node): int { self::$seen ??= new \WeakMap(); self::$total++;
  if (!isset(self::$seen[$node])) { self::$seen[$node]=true; return 0; }
  if (self::$inside) return 0; self::$inside=true; return hrtime(true); }
 public static function leave(string $kind, object $node, int $s): void { if ($s===0) return; self::$inside=false; $t=hrtime(true)-$s; $k=[];
  foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 14) as $i=>$f) { if ($i<1 || !isset($f["file"])) continue; $x=basename($f["file"],".php").":".($f["line"]??0); if (str_starts_with($x,"ExpressionAnalyzer") || str_starts_with($x,"StatementsAnalyzer")) continue; $k[]=$x; if (count($k)===4) break; }
  $k=$kind." ".substr(strrchr(get_class($node),"\\\\"),1)." ".implode(" < ",$k); self::$n[$k]=(self::$n[$k]??0)+1; self::$t[$k]=(self::$t[$k]??0)+$t; $a="ALL ".$kind; self::$n[$a]=(self::$n[$a]??0)+1; self::$t[$a]=(self::$t[$a]??0)+$t; } }
register_shutdown_function(static function (): void { if (MemoStats::$n===[]) return; arsort(MemoStats::$t); fprintf(STDERR,"STAT analyses %d\n",MemoStats::$total); foreach (array_slice(MemoStats::$t,0,120,true) as $k=>$t) fprintf(STDERR, "STAT %8.2f s %9d %s\n", $t/1e9, MemoStats::$n[$k], $k); });
');
function wrap(string $f, string $sig, string $name, string $args, string $before, string $after, bool $static): void { $s=file_get_contents($f); $p=strpos($s,$sig); assert($p!==false); $e=strpos($s,"{",$p); $head=substr($s,$p,$e-$p);
 $w=$head."{\n        $before\n        try { return ".($static?'self::':'$this->')."{$name}X($args); } finally { $after }\n    }\n\n    ".str_replace("function $name(","function {$name}X(",$head); file_put_contents($f,substr($s,0,$p).$w.substr($s,$e)); }
$A="$d/src/Psalm/Internal/Analyzer"; $M='\Psalm\MemoStats';
wrap("$A/Statements/ExpressionAnalyzer.php","public static function analyze(\n",'analyze','$statements_analyzer, $stmt, $context, $array_assignment, $from_stmt, $template_result, $assigned_to_reference',"\$ms=$M::enter(\$stmt);","$M::leave('expr', \$stmt, \$ms);",true);
wrap("$A/StatementsAnalyzer.php","private function analyzeStatement(\n",'analyzeStatement','$stmt, $context, $global_context',"\$ms=$M::enter(\$stmt);","$M::leave('stmt', \$stmt, \$ms);",false);
wrap("$A/FunctionLikeAnalyzer.php","public function analyze(\n",'analyze','$context, $type_provider, $global_context, $add_mutations, $byref_vars',"\$seen=$M::\$seen; \$in=$M::\$inside; $M::\$seen=null; if (!\$in) $M::\$inside=false;","$M::\$seen=\$seen; $M::\$inside=\$in;",false);

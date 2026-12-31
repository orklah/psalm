<?php
// php stats-apply.php <psalm dir>: counts hits, misses and the time of the misses of the memos marked in the code below
$d=$argv[1]; 
file_put_contents("$d/src/Psalm/MemoStats.php",'<?php
namespace Psalm;
final class MemoStats { public static array $n=[]; public static array $t=[];
 public static function hit(string $k): void { self::$n[$k]=(self::$n[$k]??0)+1; }
 public static function time(string $k, int $s): void { self::$n[$k]=(self::$n[$k]??0)+1; self::$t[$k]=(self::$t[$k]??0)+hrtime(true)-$s; } }
register_shutdown_function(static function (): void { if (MemoStats::$n===[]) return; ksort(MemoStats::$n); foreach (MemoStats::$n as $k=>$c) fprintf(STDERR, "STAT %-40s %12d %8.2f s\n", $k, $c, (MemoStats::$t[$k]??0)/1e9); });
');
$edits = json_decode(file_get_contents(__DIR__.'/stats-edits.json'), true);
foreach ($edits as [$f,$a,$b]) { $s=file_get_contents("$d/$f"); $n=substr_count($s,$a); echo "$f: $n\n"; if ($n) file_put_contents("$d/$f",str_replace($a,$b,$s)); }
$f="$d/src/Psalm/MemoStats.php"; $s=file_get_contents($f);
file_put_contents($f,str_replace("public static function hit(","private static bool \$inside=false;
 public static function enter(bool \$b): int { if (!\$b || self::\$inside) return 0; self::\$inside=true; return hrtime(true); }
 public static function leave(string \$k, int \$s): void { if (\$s===0) return; self::\$inside=false; self::time(\$k,\$s); }
 public static function hit(",$s));

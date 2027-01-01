<?php
final class S { public int $flags = 5; public function hasFlag(int $f): bool { return ($this->flags & $f) !== 0; } }
function raw(S $s, int $n): int { $c = 0; for ($i = 0; $i < $n; $i++) { if (($s->flags & 4) !== 0) $c++; } return $c; }
function call(S $s, int $n): int { $c = 0; for ($i = 0; $i < $n; $i++) { if ($s->hasFlag(4)) $c++; } return $c; }
$s = new S; $r = ['raw' => [], 'call' => []];
for ($k = 0; $k < 9; $k++) foreach (['raw', 'call'] as $f) { $t = hrtime(true); $f($s, 30_000_000); $r[$f][] = (hrtime(true) - $t) / 30_000_000; }
foreach ($r as &$v) { sort($v); $v = $v[4]; } printf("COST raw=%.2fns call=%.2fns diff=%.2fns\n", $r['raw'], $r['call'], $r['call'] - $r['raw']);

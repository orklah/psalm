<?php
declare(strict_types=1);
namespace Psalm\Internal;

use PhpParser\Node;
use PhpParser\NodeFinder;
use Psalm\Type\Atomic;
use Psalm\Type\Union;

/** Temporary: where the time of the passes goes */
final class LoopProbe
{
    private static array $stack = [];
    private static array $why = [];
    private static array $kinds = [];
    private static float $paused = 0.0;
    public static array $out = [];

    private static function now(): float { return hrtime(true) / 1e6 - self::$paused; }
    private static function add(string $k, float $t): void { self::$out[$k] ??= [0, 0.0]; self::$out[$k][0]++; self::$out[$k][1] += $t; }

    public static function enter(bool $draft): void
    {
        if (self::$out === []) { self::add('zz', 0); register_shutdown_function(self::dump(...)); }
        self::$stack[] = ['passes' => [], 'start' => self::now(), 'child' => [0.0, 0.0, 0.0, 0.0], 'why' => $draft ? 'first (in a draft)' : 'first', 'kinds' => '', 'saved' => [self::$why, self::$kinds]];
        self::$why = self::$kinds = [];
    }

    private static function close(): void
    {
        $f = &self::$stack[count(self::$stack) - 1]; $t = self::now();
        $f['passes'][] = [$t - $f['start'] - $f['child'][0], $f['child'], $f['why'], $f['kinds']];
        $f['start'] = $t; $f['child'] = [0.0, 0.0, 0.0, 0.0];
    }

    public static function pass(): void
    {
        self::close(); $f = &self::$stack[count(self::$stack) - 1];
        $order = ['type', 'new variable', 'array', 'mixed', 'literal', 'range', 'flags', 'ref', 'unset', 'possibly defined', 'forgotten', 'clauses', 'nodes only'];
        $why = null; foreach ($order as $o) { if (isset(self::$why[$o])) { $why = $o; break; } }
        $forced = null; foreach (self::$why as $k => $_) { if (str_starts_with($k, 'forced')) { $forced = $k; } }
        $f['why'] = $forced !== null && $why === null ? $forced : ($why ?? 'closure call'); 
        $k = array_keys(self::$kinds); sort($k); $f['kinds'] = implode('+', $k);
        self::$why = self::$kinds = [];
    }

    public static function leave(): void
    {
        self::close(); $f = array_pop(self::$stack); [self::$why, self::$kinds] = $f['saved'];
        $depth = count(self::$stack); $n = count($f['passes']); $incl = $r1 = $r2 = $r3 = 0.0;
        foreach ($f['passes'] as $i => [$own, $child, $why, $kinds]) {
            $incl += $own + $child[0];
            self::add('own depth ' . min($depth, 4) . ' pass ' . min($i + 1, 6), $own);
            if ($i > 0) { self::add('cause own: ' . $why, $own); if ($depth === 0) { self::add('cause inclusive, outermost: ' . $why, $own + $child[0]); } if ($i === 1) { self::add('kinds of pass 2, own: ' . $kinds, $own); } else { self::add('kinds of later passes, own: ' . $kinds, $own); } }
        }
        $last = $f['passes'][$n - 1]; $r1 = $last[0] + $last[1][1];
        foreach (array_slice($f['passes'], -2) as [$own, $child]) { $r2 += $own + $child[2]; }
        // two passes at most, one for a loop inside another one's second pass
        foreach (array_slice($f['passes'], -2) as $i => [$own, $child]) { $r3 += $own + ($i === 0 && $n > 1 ? $child[1] : $child[3]); }
        self::add('loops with ' . min($n, 9) . ' passes, depth ' . min($depth, 3), $incl);
        if ($depth > 0) { $p = &self::$stack[$depth - 1]['child']; $p[0] += $incl; $p[1] += $r1; $p[2] += $r2; $p[3] += $r3; }
        else { self::add('TOTAL outermost loops, as now', $incl); self::add('TOTAL one pass everywhere', $r1); self::add('TOTAL two passes at most everywhere', $r2); self::add('TOTAL two at most, inner loops once in the first one', $r3); }
    }

    public static function why(string $w): void { self::$why[$w] = true; }

    /** @param list<Node> $nodes */
    public static function changed(string $var_id, Union $type, ?Union $old, bool $before, array $nodes): void
    {
        $t = hrtime(true) / 1e6;
        if ($old === null) { $w = 'new variable'; }
        elseif ($type->getId() === $old->getId()) { $w = $type->equals($old, true, false) ? 'nodes only' : 'flags'; }
        elseif ($type->hasMixed()) { $w = 'mixed'; }
        else {
            $a = self::general($type); $b = self::general($old);
            $w = $a === $b ? (str_contains($type->getId() . $old->getId(), 'int<') ? 'range' : 'literal') : (str_contains($a . $b, 'rray') || str_contains($a . $b, 'list') ? 'array' : 'type');
        }
        self::$why[$w] = true;
        preg_match('/^(\$\w+|[^:]+::\$\w+)(.*)$/s', $var_id, $m);
        $root = $m[1] ?? $var_id; $rest = $m[2] ?? '';
        if ($rest !== '') { self::$kinds[str_contains($rest, '->') ? 'property' : 'item'] = true; }
        else { foreach (self::kindsOf($root, $nodes) as $k => $_) { self::$kinds[$k] = true; } }
        self::$paused += hrtime(true) / 1e6 - $t;
    }

    private static function general(Union $u): string
    {
        $r = []; foreach ($u->getAtomicTypes() as $a) { $r[match (true) { $a instanceof Atomic\TInt => 'int', $a instanceof Atomic\TString => 'string', $a instanceof Atomic\TFloat => 'float', $a instanceof Atomic\TBool => 'bool', default => $a->getId() }] = true; }
        ksort($r); return implode('|', array_keys($r));
    }

    private static function kindsOf(string $root, array $nodes): array
    {
        static $cache = []; $key = spl_object_id($nodes[0]) . $root; if (isset($cache[$key])) { return $cache[$key]; }
        $kinds = []; $name = ltrim($root, '$');
        $is = static function ($n) use ($name): bool { return $n instanceof Node\Expr\Variable && $n->name === $name; };
        $rootIs = static function ($n) use ($is): bool { while ($n instanceof Node\Expr\ArrayDimFetch || $n instanceof Node\Expr\PropertyFetch) { $n = $n->var; } return $is($n); };
        foreach ((new NodeFinder())->find($nodes, static fn() => true) as $n) {
            if ($n instanceof Node\Expr\Assign) {
                if ($is($n->var)) { $kinds[self::kind($n->expr)] = true; } elseif ($n->var instanceof Node\Expr\List_ || $n->var instanceof Node\Expr\Array_) { foreach ($n->var->items as $it) { if ($it && $rootIs($it->value)) { $kinds['destructured'] = true; } } } elseif ($rootIs($n->var)) { $kinds['item write'] = true; }
            } elseif ($n instanceof Node\Expr\AssignOp && $rootIs($n->var)) { $kinds[$is($n->var) ? ($n instanceof Node\Expr\AssignOp\Concat ? 'scalar' : 'arithmetic') : 'item write'] = true; }
            elseif (($n instanceof Node\Expr\PreInc || $n instanceof Node\Expr\PostInc || $n instanceof Node\Expr\PreDec || $n instanceof Node\Expr\PostDec) && $rootIs($n->var)) { $kinds['arithmetic'] = true; }
            elseif ($n instanceof Node\Stmt\Foreach_ && (($n->keyVar && $rootIs($n->keyVar)) || $rootIs($n->valueVar))) { $kinds['foreach'] = true; }
            elseif ($n instanceof Node\Arg && $rootIs($n->value)) { $kinds['passed'] = true; }
        }
        if (count($kinds) > 1) { unset($kinds['passed']); }
        return $cache[$key] = $kinds ?: ['narrowed' => true];
    }

    private static function kind(Node\Expr $e): string
    {
        return match (true) {
            $e instanceof Node\Scalar, $e instanceof Node\Expr\ConstFetch, $e instanceof Node\Expr\ClassConstFetch, $e instanceof Node\Expr\Cast, $e instanceof Node\Expr\BooleanNot, $e instanceof Node\Expr\BinaryOp\Concat,
            $e instanceof Node\Expr\BinaryOp\BooleanAnd, $e instanceof Node\Expr\BinaryOp\BooleanOr, $e instanceof Node\Expr\BinaryOp\Identical, $e instanceof Node\Expr\BinaryOp\NotIdentical, $e instanceof Node\Expr\BinaryOp\Equal, $e instanceof Node\Expr\BinaryOp\NotEqual, $e instanceof Node\Expr\Isset_, $e instanceof Node\Expr\Empty_ => 'scalar',
            $e instanceof Node\Expr\Array_ => $e->items === [] ? 'scalar' : 'array',
            $e instanceof Node\Expr\BinaryOp => 'arithmetic', $e instanceof Node\Expr\New_ => 'new', $e instanceof Node\Expr\FuncCall => 'function', $e instanceof Node\Expr\MethodCall, $e instanceof Node\Expr\StaticCall, $e instanceof Node\Expr\NullsafeMethodCall => 'method',
            $e instanceof Node\Expr\Variable => 'copy', $e instanceof Node\Expr\ArrayDimFetch, $e instanceof Node\Expr\PropertyFetch => 'fetch', default => 'other' };
    }

    private static function dump(): void
    {
        $o = ''; ksort(self::$out); foreach (self::$out as $k => [$n, $t]) { $o .= sprintf("%-100s %8d %9.0f ms\n", $k, $n, $t); }
        file_put_contents(getenv('LOOPPROBE_OUT') ?: 'php://stderr', $o, FILE_APPEND);
    }
}
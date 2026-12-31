<?php

declare(strict_types=1);

namespace Psalm\Internal;

use PhpParser\Node;
use PhpParser\NodeFinder;
use Psalm\Context;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Type\Union;
use WeakMap;

/** Temporary probe: how much of the repeated analysis of statements starts from the same inputs */
final class LoopProbe
{
    public static int $loops = 0;
    public static float $overhead = 0.0;
    private static ?float $start = null;
    /** @var ?WeakMap<Node\Stmt, array> */
    private static ?WeakMap $memo = null;
    private static ?WeakMap $mru = null;
    private static string $detail = '';
    /** @var ?WeakMap<Node\Stmt, array> */
    private static ?WeakMap $static = null;
    /** counted ancestors */
    private static int $in_repeat = 0;
    /** @var array<string, int> */
    private static array $in_hit = [];
    /** @var list<float> time of the nested statements */
    private static array $nested = [];
    /** @var array<string, array{int, float}> */
    private static array $stats = [];

    private static function add(string $key, float $time): void
    {
        self::$stats[$key] ??= [0, 0.0];
        self::$stats[$key][0]++;
        self::$stats[$key][1] += $time;
    }

    public static function init(): void
    {
        if (self::$start !== null) {
            return;
        }
        self::$start = hrtime(true) / 1e6;
        self::$memo = new WeakMap;
        self::$mru = new WeakMap;
        self::$static = new WeakMap;
        register_shutdown_function(static function (): void {
            $total = hrtime(true) / 1e6 - self::$start;
            ksort(self::$stats);
            $out = "LOOPPROBE total_ms " . round($total) . " overhead_ms " . round(self::$overhead) . "\n";
            foreach (self::$stats as $k => [$n, $t]) {
                $out .= sprintf("LOOPPROBE %-60s %9d %10.0f ms %6.2f %%\n", $k, $n, $t, 100 * $t / ($total - self::$overhead));
            }
            usort(self::$examples, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
            foreach (array_slice(self::$examples, 0, 150) as [$t, $e]) {
                $out .= sprintf("EX %6.1f %s\n", $t, strtr($e, "\n", ' '));
            }
            file_put_contents(getenv('LOOPPROBE_OUT') ?: 'php://stderr', $out, FILE_APPEND);
        });
    }

    /** @return array{array<string, true>, bool, bool, bool, ?string, bool} */
    private static function describe(Node\Stmt $stmt): array
    {
        if (isset(self::$static[$stmt])) {
            return self::$static[$stmt];
        }
        $vars = [];
        $dynamic = $jumps = $calls = $closure = false;
        foreach ((new NodeFinder)->find([$stmt], static fn(): bool => true) as $n) {
            if ($n instanceof Node\Expr\Variable) {
                if (is_string($n->name)) {
                    $vars['$' . $n->name] = true;
                } else {
                    $dynamic = true;
                }
            } elseif ($n instanceof Node\Expr\Include_ || $n instanceof Node\Expr\Eval_ || $n instanceof Node\Stmt\Goto_ || $n instanceof Node\Stmt\Label
                || $n instanceof Node\Stmt\Function_ || $n instanceof Node\Stmt\ClassLike || $n instanceof Node\Stmt\Global_ || $n instanceof Node\Stmt\Static_) {
                $dynamic = true;
            } elseif ($n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name
                && in_array(strtolower($n->name->getLast()), ['compact', 'extract', 'get_defined_vars', 'parse_str', 'func_get_args'], true)) {
                $dynamic = true;
            } elseif ($n instanceof Node\Stmt\Break_ || $n instanceof Node\Stmt\Continue_ || $n instanceof Node\Stmt\Return_ || $n instanceof Node\Expr\Throw_ || $n instanceof Node\Expr\Exit_
                || $n instanceof Node\Expr\Yield_ || $n instanceof Node\Expr\YieldFrom) {
                $jumps = true;
            } elseif ($n instanceof Node\Expr\Closure || $n instanceof Node\Expr\ArrowFunction) {
                $closure = true;
            }
        }
        $overwritten = null;
        if ($stmt instanceof Node\Stmt\Expression && $stmt->expr instanceof Node\Expr\Assign
            && $stmt->expr->var instanceof Node\Expr\Variable && is_string($name = $stmt->expr->var->name)
            && !(new NodeFinder)->findFirst([$stmt->expr->expr], static fn(Node $n): bool => $n instanceof Node\Expr\Variable && $n->name === $name)) {
            $overwritten = '$' . $name;
        }
        $compound = StatementsAnalyzer::getNestedStatements($stmt) !== [];
        $def = $exp = $wr = $props = [];
        self::walk($stmt, $def, $exp, $wr);
        foreach ((new NodeFinder)->find([$stmt], static fn(): bool => true) as $n) {
            if ($n instanceof Node\Expr\PropertyFetch || $n instanceof Node\Expr\NullsafePropertyFetch || $n instanceof Node\Expr\StaticPropertyFetch) {
                $props[$n->name instanceof Node\Identifier ? $n->name->name : '*'] = true;
            } elseif ($n instanceof Node\Expr\CallLike) {
                $calls = true;
            }
        }
        return self::$static[$stmt] = [$vars, $dynamic, $jumps, $closure, $overwritten, $compound, $def, $exp, $wr, $props, $calls];
    }

    /**
     * @param array<string,true> $def definitely assigned
     * @param array<string,true> $exp read before
     * @param array<string,true> $wr maybe assigned
     */
    private static function walk(mixed $n, array &$def, array &$exp, array &$wr): void
    {
        if (is_array($n)) {
            foreach ($n as $m) {
                self::walk($m, $def, $exp, $wr);
            }
            return;
        }
        if (!$n instanceof Node) {
            return;
        }
        if ($n instanceof Node\Expr\Variable) {
            if (is_string($n->name) && !isset($def['$' . $n->name])) {
                $exp['$' . $n->name] = true;
            }
            return;
        }
        if ($n instanceof Node\Expr\Assign) {
            self::walk($n->expr, $def, $exp, $wr);
            if ($n->var instanceof Node\Expr\Variable && is_string($n->var->name)) {
                $def['$' . $n->var->name] = $wr['$' . $n->var->name] = true;
            } elseif ($n->var instanceof Node\Expr\List_ || $n->var instanceof Node\Expr\Array_) {
                foreach ($n->var->items as $i) {
                    if ($i !== null) {
                        self::walk($i->key, $def, $exp, $wr);
                        if ($i->value instanceof Node\Expr\Variable && is_string($i->value->name)) {
                            $def['$' . $i->value->name] = $wr['$' . $i->value->name] = true;
                        } else {
                            self::walk($i->value, $def, $exp, $wr);
                        }
                    }
                }
            } else {
                self::walk($n->var, $def, $exp, $wr);
            }
            return;
        }
        $maybe = static function (mixed ...$parts) use (&$def, &$exp, &$wr): array {
            $d = $def;
            foreach ($parts as $p) {
                self::walk($p, $d, $exp, $wr);
            }
            return $d;
        };
        if ($n instanceof Node\Stmt\If_) {
            self::walk($n->cond, $def, $exp, $wr);
            $ds = [$maybe($n->stmts)];
            foreach ($n->elseifs as $e) {
                $ds[] = $maybe($e->cond, $e->stmts);
            }
            $ds[] = $n->else ? $maybe($n->else->stmts) : $def;
            $def += array_intersect_key(...$ds);
            return;
        }
        if ($n instanceof Node\Expr\BinaryOp\BooleanAnd || $n instanceof Node\Expr\BinaryOp\BooleanOr || $n instanceof Node\Expr\BinaryOp\Coalesce) {
            self::walk($n->left, $def, $exp, $wr);
            $maybe($n->right);
            return;
        }
        if ($n instanceof Node\Expr\Ternary) {
            self::walk($n->cond, $def, $exp, $wr);
            $maybe($n->if);
            $maybe($n->else);
            return;
        }
        if ($n instanceof Node\Stmt\Foreach_) {
            self::walk($n->expr, $def, $exp, $wr);
            $d = $def;
            foreach ([$n->keyVar, $n->valueVar] as $v) {
                if ($v instanceof Node\Expr\Variable && is_string($v->name)) {
                    $d['$' . $v->name] = $wr['$' . $v->name] = true;
                } else {
                    self::walk($v, $d, $exp, $wr);
                }
            }
            self::walk($n->stmts, $d, $exp, $wr);
            return;
        }
        if ($n instanceof Node\Stmt\For_) {
            self::walk($n->init, $def, $exp, $wr);
            $maybe($n->cond, $n->stmts, $n->loop);
            return;
        }
        if ($n instanceof Node\Stmt\While_ || $n instanceof Node\Stmt\Do_) {
            $maybe($n->cond, $n->stmts);
            return;
        }
        if ($n instanceof Node\Stmt\TryCatch) {
            $maybe($n->stmts);
            foreach ($n->catches as $c) {
                $d = $def;
                if ($c->var !== null && is_string($c->var->name)) {
                    $d['$' . $c->var->name] = $wr['$' . $c->var->name] = true;
                }
                self::walk($c->stmts, $d, $exp, $wr);
            }
            self::walk($n->finally, $def, $exp, $wr);
            return;
        }
        if ($n instanceof Node\Stmt\Switch_) {
            self::walk($n->cond, $def, $exp, $wr);
            foreach ($n->cases as $c) {
                $maybe($c->cond, $c->stmts);
            }
            return;
        }
        if ($n instanceof Node\Expr\Match_) {
            self::walk($n->cond, $def, $exp, $wr);
            foreach ($n->arms as $c) {
                $maybe($c);
            }
            return;
        }
        foreach ($n->getSubNodeNames() as $name) {
            self::walk($n->$name, $def, $exp, $wr);
        }
    }

    /** @var array<string, array{int, float}> */
    private static array $examples = [];

    private static function type(Union $t): string
    {
        $flags = '';
        foreach (['from_docblock', 'kind_from_docblock', 'from_calculation', 'from_array_key', 'from_property', 'from_static_property', 'from_global_state',
            'possibly_filled_by_include', 'possibly_missing_offset', 'offset_asserted_set', 'initialized', 'checked', 'failed_reconciliation', 'ignore_nullable_issues',
            'ignore_falsable_issues', 'ignore_isset', 'possibly_undefined', 'possibly_undefined_from_try', 'explicit_never', 'had_template', 'by_ref', 'reference_free',
            'closure_state', 'allow_mutations', 'has_mutations', 'propagate_parent_nodes', 'different'] as $f) {
            $flags .= $t->$f ? '1' : '0';
        }
        return $t->getId() . '#' . $flags;
    }

    /** @return array<string, string> */
    private static function inputs(array $vars, Context $context): array
    {
        $roots = $vars;
        $clauses = $all_clauses = '';
        foreach ($context->references_in_scope as $a => $b) {
            $roots[$a] = $roots[$b] = true;
        }
        $pending = $context->clauses;
        do {
            $again = false;
            foreach ($pending as $k => $clause) {
                foreach ($clause->possibilities as $var_id => $_) {
                    $root = substr($var_id, 0, strcspn($var_id, '[-:('));
                    if (isset($roots[$root]) || !str_starts_with($var_id, '$') || str_contains($var_id, '->') || str_contains($var_id, '(')) {
                        foreach ($clause->possibilities as $v => $_2) {
                            $r = substr($v, 0, strcspn($v, '[-:('));
                            if (!isset($roots[$r])) {
                                $roots[$r] = true;
                                $again = true;
                            }
                        }
                        unset($pending[$k]);
                        break;
                    }
                }
            }
        } while ($again);
        foreach ($context->clauses as $k => $clause) {
            $all_clauses .= $clause->hash . ',';
            if (!isset($pending[$k])) {
                $clauses .= $clause->hash . ',';
            }
        }
        $types = $parents = $undef = [];
        foreach ($context->vars_in_scope as $var_id => $type) {
            $var_id = (string) $var_id;
            $root = substr($var_id, 0, strcspn($var_id, '[-:('));
            if (isset($roots[$root]) || str_contains($var_id, '->') || str_contains($var_id, '::') || str_contains($var_id, '(')) {
                $types[$var_id] = self::type($type);
                $p = array_keys($type->parent_nodes);
                sort($p);
                $parents[$var_id] = md5(implode("\n", $p));
            }
        }
        ksort($types);
        ksort($parents);
        $flags = '';
        foreach (['inside_conditional', 'inside_isset', 'inside_call', 'inside_general_use', 'inside_return', 'inside_assignment', 'inside_try', 'check_classes', 'check_variables',
            'check_methods', 'check_consts', 'check_functions', 'inside_loop', 'inside_finally', 'inside_negation', 'capabilities', 'has_returned', 'collect_initializations',
            'collect_exceptions', 'error_suppressing', 'branch_point'] as $f) {
            $flags .= (int) $context->$f . ',';
        }
        $flags .= md5(serialize([array_keys($context->phantom_classes), array_keys($context->phantom_functions), $context->phantom_files, $context->break_types,
            $context->references_in_scope, array_keys($context->references_to_external_scope), $context->included_files,
            array_keys($context->byref_constraints), array_keys($context->null_array_offsets_read), array_keys($context->constants)]));
        return ['types' => $types, 'parents' => $parents, 'clauses' => $clauses, 'all_clauses' => $all_clauses, 'flags' => $flags];
    }

    /** @return array<mixed> */
    public static function before(Node\Stmt $stmt, Context $context): array
    {
        $t = hrtime(true) / 1e6;
        self::init();
        [$vars, $dynamic, $jumps, $closure, $overwritten, $compound, $def, $exp, $wr, $props, $calls] = self::describe($stmt);
        $in = self::inputs($vars, $context);
        $old = self::$memo[$stmt] ?? null;
        $hits = [];
        $reason = 'first';
        if ($old !== null) {
            if ($dynamic) {
                $reason = 'dynamic';
            } elseif ($old['flags'] !== $in['flags']) {
                $reason = 'flags';
            } elseif ($old['clauses'] !== $in['clauses']) {
                $reason = 'clauses';
            } elseif ($old['types'] !== $in['types']) {
                $kinds = $detail = [];
                $d = array_diff_assoc($in['types'], $old['types']) + array_diff_assoc($old['types'], $in['types']);
                foreach ($d as $v => $_) {
                    $root = substr($v, 0, strcspn($v, '[-:('));
                    $o = $old['types'][$v] ?? null;
                    $c = $in['types'][$v] ?? null;
                    if (str_contains($v, '->') || str_contains($v, '::') || str_contains($v, '(')) {
                        $name = substr($v, max((int) strrpos($v, '->'), (int) strrpos($v, '::')) + 2);
                        $named = isset($props['*']) || array_any(array_keys($props), static fn(string $p): bool => str_contains($v, $p)) || (str_contains($v, '(') && $calls);
                        $k = $named ? 'P.named' : ($calls ? 'P.call' : 'P.nocall');
                    } else {
                        $role = isset($exp[$root]) ? 'read' : (isset($def[$root]) ? 'def' : (isset($wr[$root]) ? 'maybe' : 'linked'));
                        $what = $o === null ? 'new' : ($c === null ? 'gone' : (strstr($o, '#', true) === strstr($c, '#', true) ? 'flag' : 'type'));
                        if ($what === 'flag') {
                            $fo = substr(strrchr($o, '#'), 1);
                            $fc = substr(strrchr($c, '#'), 1);
                            for ($i = 0; $i < strlen($fo); $i++) {
                                if ($fo[$i] !== ($fc[$i] ?? '')) {
                                    $what .= $i;
                                }
                            }
                        }
                        $k = "$role.$what" . (str_contains($v, '[') ? '.offset' : '');
                    }
                    $kinds[$k] = true;
                    $detail[] = "$k $v: " . substr((string) $o, 0, 60) . ' => ' . substr((string) $c, 0, 60);
                }
                ksort($kinds);
                $reason = 'T ' . implode(',', array_keys($kinds));
                $hits = $kinds !== [] && array_diff_key($kinds, ['def.new' => 1, 'def.gone' => 1, 'def.type' => 1, 'def.flag16' => 1, 'P.nocall' => 1]) === [] ? ['4_overwritten' => true] : [];
                self::$detail = implode(' | ', array_slice($detail, 0, 3));
            } elseif ($old['parents'] !== $in['parents']) {
                $reason = 'parents';
                $d = array_diff_assoc($in['parents'], $old['parents']);
                if ($overwritten !== null && array_keys($d) === [$overwritten]) {
                    $reason = 'parents_overwritten';
                }
            } else {
                $reason = 'same';
                $hits['1_any'] = true;
                if ($old['all_clauses'] === $in['all_clauses']) {
                    $hits['2_same_all_clauses'] = true;
                }
                if (!$jumps) {
                    $hits['3_no_jump'] = true;
                }
            }
            if ($reason === 'parents_overwritten') {
                $hits['4_overwritten'] = true;
            }
            if ($hits !== [] && isset($hits['1_any'])) {
                $hits['4_overwritten'] = true;
            }
        }
        $all = self::$mru[$stmt] ?? [];
        foreach ($all as $rec) {
            if (!$dynamic && $rec['flags'] === $in['flags'] && $rec['clauses'] === $in['clauses'] && $rec['types'] === $in['types'] && $rec['parents'] === $in['parents']) {
                $hits['5_mru'] = true;
            }
        }
        array_unshift($all, $in);
        self::$mru[$stmt] = array_slice($all, 0, 6);
        self::$memo[$stmt] = $in;
        $where = self::$loops > 0 ? 'loop' : 'else';
        $was_repeat = self::$in_repeat;
        $outer_hits = self::$in_hit;
        if ($reason !== 'first') {
            self::$in_repeat++;
            foreach ($hits as $h => $_) {
                self::$in_hit[$h] = ($outer_hits[$h] ?? 0) + 1;
            }
        }
        self::$nested[] = 0.0;
        $now = hrtime(true) / 1e6;
        self::$overhead += $now - $t;
        return [$now, self::$overhead, $reason, $hits, $where, $was_repeat, $outer_hits, $compound, $stmt::class, $where === 'loop' && str_starts_with($reason, 'T ') ? $stmt->getStartLine() . ' ' . self::$detail : null];
    }

    /** @param array<mixed> $s */
    public static function after(array $s): void
    {
        $now = hrtime(true) / 1e6;
        [$start, $overhead, $reason, $hits, $where, $was_repeat, $outer_hits, $compound, $class, $example] = $s;
        $time = $now - $start - (self::$overhead - $overhead);
        $own = $time - array_pop(self::$nested);
        if (self::$nested !== []) {
            self::$nested[count(self::$nested) - 1] += $time;
        }
        if ($reason !== 'first') {
            if ($was_repeat === 0) {
                self::add("$where repeated (outermost)", $time);
            }
            foreach ($hits as $h => $_) {
                if (($outer_hits[$h] ?? 0) === 0) {
                    self::add("$where hit $h", $time);
                }
            }
            if (($outer_hits['4_overwritten'] ?? 0) === 0 && !isset($hits['4_overwritten'])) {
                self::add("$where miss own time " . ($compound ? 'compound' : 'leaf') . " $reason", $own);
                if ($example !== null && $own > 1) {
                    self::$examples[] = [$own, substr($class, 20) . ' ' . $example];
                }
                if ($compound) {
                    self::add("$where miss compound " . substr($class, 20), $own);
                }
            }
        }
        self::$in_repeat = $was_repeat;
        self::$in_hit = $outer_hits;
        self::$overhead += hrtime(true) / 1e6 - $now;
    }

    public static function time(string $key, float $since, float $overhead_then): void
    {
        self::add($key, hrtime(true) / 1e6 - $since - (self::$overhead - $overhead_then));
    }
}

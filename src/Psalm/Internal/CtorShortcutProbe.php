<?php

declare(strict_types=1);

namespace Psalm\Internal;

use PhpParser\Node;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Internal\MethodIdentifier;
use Psalm\IssueBuffer;
use Psalm\Storage\ClassLikeStorage;
use Throwable;

/**
 * Diagnostic only (PSALM_CTOR_PROBE=<file>): the initialisation passes a wider constructorInitializesFirst() would skip
 *
 * A: follows parent::__construct(); B: A + statements that don't use $this; C: B + reads of properties already assigned
 *
 * @internal
 * @psalm-suppress all
 */
final class CtorShortcutProbe
{
    public static ?bool $on = null;
    private static int $start = 0;
    private static array $rows = [];
    private static array $ctors = [];
    private static int $skipped_today = 0;
    private static int $begin = 0;
    private static string $why = '';

    public static function on(): bool
    {
        if (self::$on === null) {
            self::$on = (bool) getenv('PSALM_CTOR_PROBE');
            if (self::$on) {
                self::$start = hrtime(true);
                register_shutdown_function([self::class, 'dump']);
            }
        }
        return self::$on;
    }

    public static function skipped(): void
    {
        self::$skipped_today++;
    }

    /** @param array<string, true> $unassigned */
    public static function begin(
        Codebase $codebase,
        Node\FunctionLike $ctor,
        array $unassigned,
        ClassLikeStorage $storage,
        bool $guarded,
    ): array {
        $row = ['class' => $storage->name, 'guarded' => $guarded];
        $t = hrtime(true);
        foreach (['A', 'B', 'C'] as $mode) {
            self::$why = '';
            $left = $unassigned;
            $assigned = [];
            $r = self::walk($codebase, $ctor->getStmts() ?? [], $left, $assigned, $storage, $mode, 0);
            $row[$mode] = $r !== 'fail' && $left === [];
            $row['why' . $mode] = $row[$mode] ? '' : (self::$why ?: 'left-unassigned');
        }
        $row['probe_ns'] = hrtime(true) - $t;
        $row['issues'] = self::issues();
        self::$begin = hrtime(true);
        return $row;
    }

    public static function end(array $row): void
    {
        $row['ns'] = hrtime(true) - self::$begin;
        self::$rows[] = $row;
    }

    /** once the properties are checked: what the pass reported */
    public static function issuesAfter(): void
    {
        $last = count(self::$rows) - 1;
        $new = [];
        foreach (self::issues() as $k => $n) {
            if ($n > (self::$rows[$last]['issues'][$k] ?? 0)) {
                $new[$k] = $n - (self::$rows[$last]['issues'][$k] ?? 0);
            }
        }
        self::$rows[$last]['issues'] = $new;
    }

    private static function issues(): array
    {
        $c = [];
        foreach (IssueBuffer::getIssuesData() as $issues) {
            foreach ($issues as $i) {
                $c[$i->type] = ($c[$i->type] ?? 0) + 1;
            }
        }
        return $c;
    }

    /** @return 'done'|'continue'|'fail' */
    private static function walk(
        Codebase $codebase,
        array $stmts,
        array &$unassigned,
        array &$assigned,
        ClassLikeStorage $storage,
        string $mode,
        int $depth,
    ): string {
        $finder = new NodeFinder();
        if ($finder->findFirst(
            $stmts,
            static fn(Node $n): bool => $n instanceof Node\Stmt\Unset_
                || $n instanceof Node\Expr\Include_ || $n instanceof Node\Expr\Eval_,
        ) !== null) {
            self::$why = 'unset-include';
            return 'fail';
        }

        foreach ($stmts as $stmt) {
            if ($unassigned === []) {
                return 'done';
            }
            if ($stmt instanceof Node\Stmt\Nop) {
                continue;
            }
            $expr = $stmt instanceof Node\Stmt\Expression ? $stmt->expr : null;

            if ($expr instanceof Node\Expr\Assign
                && $expr->var instanceof Node\Expr\PropertyFetch
                && $expr->var->var instanceof Node\Expr\Variable
                && $expr->var->var->name === 'this'
                && $expr->var->name instanceof Node\Identifier
            ) {
                if (self::reaches([$expr->expr], $storage, $assigned, $mode)) {
                    self::$why = 'assign-uses-this';
                    return 'fail';
                }
                unset($unassigned[$expr->var->name->name]);
                $assigned[$expr->var->name->name] = true;
                continue;
            }

            if ($expr instanceof Node\Expr\StaticCall
                && $expr->class instanceof Node\Name
                && $expr->name instanceof Node\Identifier
                && strtolower($expr->name->name) === '__construct'
                && !$expr->isFirstClassCallable()
                && ($parent = self::ancestor($expr->class, $storage)) !== null
            ) {
                if (self::reaches($expr->args, $storage, $assigned, $mode)) {
                    self::$why = 'parent-args-use-this';
                    return 'fail';
                }
                $r = self::parentCtor($codebase, $parent, $unassigned, $assigned, $mode, $depth);
                if ($r !== 'continue') {
                    return $r;
                }
                continue;
            }

            if ($mode === 'A') {
                self::$why = 'other-statement';
                return 'fail';
            }
            if (self::reaches([$stmt], $storage, $assigned, $mode)) {
                self::$why = 'statement-uses-this' . ($depth > 0 ? '-in-parent' : '');
                return 'fail';
            }
            if ($finder->findFirst(
                [$stmt],
                static fn(Node $n): bool => $n instanceof Node\Stmt\Return_ || $n instanceof Node\Stmt\Goto_,
            ) !== null) {
                self::$why = 'return';
                return 'fail';
            }
        }

        return $unassigned === [] ? 'done' : 'continue';
    }

    private static function ancestor(Node\Name $name, ClassLikeStorage $storage): ?string
    {
        $lc = strtolower((string) ($name->getAttribute('resolvedName') ?? $name->toString()));
        if ($lc === 'parent' || strtolower($name->toString()) === 'parent') {
            return $storage->parent_class !== null ? strtolower($storage->parent_class) : null;
        }
        return isset($storage->parent_classes[$lc]) ? $lc : null;
    }

    private static function reaches(array $nodes, ClassLikeStorage $storage, array $assigned, string $mode): bool
    {
        $reads = [];
        if ($mode === 'C') {
            foreach ((new NodeFinder())->findInstanceOf($nodes, Node\Expr\PropertyFetch::class) as $f) {
                if ($f->var instanceof Node\Expr\Variable && $f->var->name === 'this'
                    && $f->name instanceof Node\Identifier && isset($assigned[$f->name->name])
                ) {
                    $reads[spl_object_id($f->var)] = true;
                }
            }
        }
        return (new NodeFinder())->findFirst($nodes, static function (Node $node) use ($storage, $reads): bool {
            if ($node instanceof Node\Expr\Variable) {
                return (!is_string($node->name) || $node->name === 'this') && !isset($reads[spl_object_id($node)]);
            }
            if (!$node instanceof Node\Expr\StaticCall) {
                return false;
            }
            $c = $node->class instanceof Node\Name ? $node->class->getAttribute('resolvedName') : null;
            if (!is_string($c)) {
                return true;
            }
            $c = strtolower($c);
            return in_array($c, ['self', 'static', 'parent'], true)
                || $c === strtolower($storage->name) || isset($storage->parent_classes[$c]);
        }) !== null;
    }

    private static function parentCtor(
        Codebase $codebase,
        string $parent_lc,
        array &$unassigned,
        array &$assigned,
        string $mode,
        int $depth,
    ): string {
        $provider = $codebase->classlike_storage_provider;
        if ($depth > 20 || !$provider->has($parent_lc)) {
            self::$why = 'parent-unknown';
            return 'fail';
        }
        $id = $provider->get($parent_lc)->declaring_method_ids['__construct'] ?? null;
        if ($id === null) {
            self::$why = 'parent-no-ctor';
            return 'fail';
        }
        $declaring = $provider->get($id->fq_class_name);
        $method = $declaring->methods[$id->method_name] ?? null;
        if ($method === null || $declaring->is_trait || $method->abstract) {
            self::$why = 'parent-trait-or-abstract';
            return 'fail';
        }
        if (!$declaring->user_defined || $declaring->stubbed) {
            // the pass doesn't follow these either, and takes the properties of a stubbed class as set
            if ($declaring->stubbed) {
                foreach ($declaring->properties as $name => $_) {
                    unset($unassigned[$name]);
                    $assigned[$name] = true;
                }
            }
            return $unassigned === [] ? 'done' : 'continue';
        }
        $node = self::$ctors[$id->fq_class_name] ??= self::findCtor($codebase, $declaring, $method) ?? false;
        if ($node === false) {
            self::$why = 'parent-ast-not-found';
            return 'fail';
        }
        foreach ($node->params as $param) {
            if ($param->flags !== 0 && $param->var instanceof Node\Expr\Variable && is_string($param->var->name)) {
                unset($unassigned[$param->var->name]);
                $assigned[$param->var->name] = true;
            }
        }
        return self::walk($codebase, $node->stmts ?? [], $unassigned, $assigned, $declaring, $mode, $depth + 1);
    }

    private static function findCtor(Codebase $codebase, ClassLikeStorage $declaring, object $method): ?Node\Stmt\ClassMethod
    {
        $location = $method->location ?? $method->stmt_location;
        if ($location === null) {
            return null;
        }
        try {
            $stmts = $codebase->getStatementsForFile($location->file_path);
        } catch (Throwable) {
            return null;
        }
        return (new NodeFinder())->findFirst(
            $stmts,
            static fn(Node $n): bool => $n instanceof Node\Stmt\ClassMethod
                && strtolower($n->name->name) === '__construct'
                && $n->getStartFilePos() <= $location->raw_file_start
                && $n->getEndFilePos() >= $location->raw_file_start,
        );
    }

    public static function dump(): void
    {
        $sum = ['passes' => count(self::$rows), 'skipped_today' => self::$skipped_today,
            'run_s' => round((hrtime(true) - self::$start) / 1e9, 2), 'pass_s' => 0, 'probe_s' => 0];
        $modes = [];
        $why = [];
        foreach (self::$rows as $r) {
            $s = $r['ns'] / 1e9;
            $sum['pass_s'] += $s;
            $sum['probe_s'] += $r['probe_ns'] / 1e9;
            foreach (['A', 'B', 'C'] as $m) {
                if ($r[$m]) {
                    $k = $r['guarded'] ? 'blocked_by_untyped_or_skipped_body' : 'skippable';
                    $modes[$m][$k]['n'] = ($modes[$m][$k]['n'] ?? 0) + 1;
                    $modes[$m][$k]['s'] = ($modes[$m][$k]['s'] ?? 0) + $s;
                    if ($r['issues'] !== []) {
                        $modes[$m][$k]['with_issues'][$r['class']] = $r['issues'];
                    }
                } else {
                    $why[$m][$r['why' . $m]]['n'] = ($why[$m][$r['why' . $m]]['n'] ?? 0) + 1;
                    $why[$m][$r['why' . $m]]['s'] = ($why[$m][$r['why' . $m]]['s'] ?? 0) + $s;
                }
            }
        }
        usort(self::$rows, static fn($a, $b) => $b['ns'] <=> $a['ns']);
        file_put_contents(getenv('PSALM_CTOR_PROBE'), json_encode([
            'sum' => $sum, 'modes' => $modes, 'why' => $why, 'top' => array_slice(self::$rows, 0, 25),
        ], JSON_PRETTY_PRINT | JSON_PARTIAL_OUTPUT_ON_ERROR));
    }
}

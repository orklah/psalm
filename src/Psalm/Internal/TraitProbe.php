<?php

declare(strict_types=1);

namespace Psalm\Internal;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use Psalm\Storage\ClassLikeStorage;

/** @internal */
final class TraitProbe
{
    /** @var list<array<string, mixed>> */
    private static array $rows = [];
    /** @var array<string, array<string, int>> */
    private static array $users = [];
    private static bool $registered = false;

    public static function now(): float
    {
        $u = getrusage();

        return $u['ru_utime.tv_sec'] + $u['ru_utime.tv_usec'] / 1e6;
    }

    public static function record(string $trait, ClassMethod $method, bool $depends, bool $project, float $s, ClassLikeStorage $class): void
    {
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function(static function (): void {
                file_put_contents((string) getenv('PSALM_INIT_PROBE'), json_encode(
                    ['total' => self::now(), 'pass_total' => 0, 'only_in_pass' => [], 'passes' => [], 'traits' => self::$rows],
                    JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
                ));
            });
        }

        $id = $trait . '::' . $method->name->name;
        $like = self::members($method, $class);
        $n = self::$users[$id]['*'] = (self::$users[$id]['*'] ?? 0) + 1;
        $m = self::$users[$id][$like] = (self::$users[$id][$like] ?? 0) + 1;
        self::$rows[] = ['m' => $id, 'n' => $n, 'like' => $m, 'depends' => $depends, 'project' => $project, 'k' => \Psalm\Internal\Analyzer\TraitBodyReplays::$probe_key, 's' => $s];
    }

    /** where the members that the method names on its class are declared, and with which types */
    private static function members(ClassMethod $method, ClassLikeStorage $class): string
    {
        $names = [];

        foreach ((new NodeFinder())->find([$method], static fn(Node $n): bool => $n instanceof Expr) as $n) {
            $of_class = ($n instanceof Expr\MethodCall || $n instanceof Expr\PropertyFetch)
                ? $n->var instanceof Expr\Variable && $n->var->name === 'this'
                : (($n instanceof Expr\StaticCall || $n instanceof Expr\StaticPropertyFetch || $n instanceof Expr\ClassConstFetch)
                    && $n->class instanceof Name && $n->class->isSpecialClassName());

            if (!$of_class || !$n->name instanceof Identifier) {
                continue;
            }

            $name = $n->name->name;

            if ($n instanceof Expr\MethodCall || $n instanceof Expr\StaticCall) {
                $names['m' . $name] = (string) ($class->declaring_method_ids[strtolower($name)] ?? '?');
            } elseif ($n instanceof Expr\ClassConstFetch) {
                $names['c' . $name] = ($class->constants[$name] ?? null)?->type?->getId() ?? '?';
            } else {
                $names['p' . $name] = $class->declaring_property_ids[$name] ?? '?';
            }
        }

        ksort($names);

        return (string) json_encode($names);
    }
}

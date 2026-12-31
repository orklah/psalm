<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Parser;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\PhpVersion;
use PhpParser\PrettyPrinter\Standard;
use Psalm\Internal\Parser\NodeChildren;
use Psalm\Internal\Parser\NodeWalker;
use Psalm\Internal\Parser\ParserFactory;

use function array_filter;
use function array_values;
use function str_starts_with;

final class NodeWalkerTest extends TestCase
{
    private const CODE = <<<'PHP'
        <?php
        namespace A;
        f(1);
        class B extends C {
            public ?int $p = 1 + 2;
            function m(int $a, $b = [1, 'k' => 2]): ?string { return $a ? $this->p : "x$b[1]y"; }
        }
        if ($a) { g($b, fn() => $c, ...$d); } elseif (!$e) { h(); } else { }
        foreach ([$a, function () { i(); }, &$x, $$y] as $k => $v) { unset($v['a']['b']); }
        $a = /* c */ $b . (/** d */ $c) . k(/** e */ $f);
        PHP;

    /**
     * @param 'enter'|'leave' $when
     * @param array<Node>|Node|int $result what the visitor returns for the call of $function
     */
    #[DataProvider('results')]
    #[Test]
    public function nodesAreReplacedAsByPhpParser(string $when, string $class, array|Node|int $result): void
    {
        [$expected, $expected_calls] = self::traverse(NodeTraverser::class, $when, $class, $result);
        [$actual, $calls] = self::traverse(NodeWalker::class, $when, $class, $result);

        $this->assertSame($expected, $actual);
        $this->assertSame(
            // the walker skips the names
            array_values(array_filter(
                $expected_calls,
                static fn(string $call): bool => !str_starts_with($call, 'enter Name')
                    && !str_starts_with($call, 'leave Name')
                    && !str_starts_with($call, 'enter Identifier')
                    && !str_starts_with($call, 'leave Identifier')
                    && !str_starts_with($call, 'enter VarLikeIdentifier')
                    && !str_starts_with($call, 'leave VarLikeIdentifier'),
            )),
            $calls,
        );
    }

    /**
     * @return iterable<string, array{string, class-string<Node>, array<Node>|Node|int}>
     */
    public static function results(): iterable
    {
        $statement = new Stmt\Echo_([new Expr\Variable('new')]);

        foreach (['enter', 'leave'] as $when) {
            yield "$when: nothing" => [$when, Stmt\Echo_::class, 0];
            yield "$when: a statement" => [$when, Stmt\Expression::class, $statement];
            yield "$when: several statements" => [$when, Stmt\Expression::class, [$statement, $statement]];
            yield "$when: no statement" => [$when, Stmt\Expression::class, NodeVisitor::REMOVE_NODE];
            yield "$when: an expression" => [$when, Expr\FuncCall::class, new Expr\Variable('new')];
            yield "$when: stop in a list" => [$when, Stmt\If_::class, NodeVisitor::STOP_TRAVERSAL];
            yield "$when: stop in a property" => [$when, Expr\Ternary::class, NodeVisitor::STOP_TRAVERSAL];
            yield "$when: null" => [$when, Stmt\Else_::class, NodeVisitor::REPLACE_WITH_NULL];
        }

        yield 'enter: not the children' => ['enter', Stmt\Class_::class, NodeVisitor::DONT_TRAVERSE_CHILDREN];
        yield 'enter: not the children of an expression' => [
            'enter',
            Expr\Closure::class,
            NodeVisitor::DONT_TRAVERSE_CHILDREN,
        ];
    }

    #[Test]
    public function ignoredNodesAreWalkedThrough(): void
    {
        $visitor = self::createVisitor('enter', Stmt\Echo_::class, 0);
        (new NodeWalker($visitor, NodeChildren::PLAIN + [Expr\Variable::class => NodeChildren::NAMED_VARIABLE], true))
            ->traverse(self::parse());

        $entered = array_values(array_filter(
            $visitor->calls,
            static fn(string $call): bool => str_starts_with($call, 'enter Expr') || str_starts_with($call, 'enter Ar'),
        ));

        $this->assertSame([
            'enter Expr_FuncCall',
            'enter Expr_PropertyFetch',
            'enter Expr_FuncCall',
            // an argument holding a closure, and an unpacked one
            'enter Arg',
            'enter Expr_ArrowFunction',
            'enter Arg',
            'enter Expr_FuncCall',
            'enter ArrayItem',
            'enter Expr_Closure',
            'enter Expr_FuncCall',
            // by reference
            'enter ArrayItem',
            // `$$y`
            'enter Expr_Variable',
            'enter Expr_Assign',
            // the outermost nodes after each comment
            'enter Expr_BinaryOp_Concat',
            'enter Expr_Variable',
            'enter Expr_FuncCall',
            'enter Arg',
        ], $entered);
    }

    /**
     * @param class-string<NodeTraverser>|class-string<NodeWalker> $traverser
     * @param array<Node>|Node|int $result
     * @return array{string, list<string>}
     */
    private static function traverse(string $traverser, string $when, string $class, array|Node|int $result): array
    {
        $visitor = self::createVisitor($when, $class, $result);
        $statements = (new $traverser($visitor))->traverse(self::parse());

        return [(new Standard())->prettyPrint($statements), $visitor->calls];
    }

    /** @return array<Stmt> */
    private static function parse(): array
    {
        return ParserFactory::create(PhpVersion::fromString('8.4'))->parse(self::CODE) ?? [];
    }

    /**
     * @param array<Node>|Node|int $result
     */
    private static function createVisitor(string $when, string $class, array|Node|int $result): NodeVisitorAbstract
    {
        return new class ($when, $class, $result) extends NodeVisitorAbstract {
            /** @var list<string> */
            public array $calls = [];

            /**
             * @param array<Node>|Node|int $result
             */
            public function __construct(
                private readonly string $when,
                private readonly string $class,
                private readonly array|Node|int $result,
            ) {
            }

            #[Override]
            public function enterNode(Node $node): array|Node|int|null
            {
                $this->calls[] = 'enter ' . $node->getType();

                return $this->when === 'enter' && $node instanceof $this->class ? $this->result : null;
            }

            #[Override]
            public function leaveNode(Node $node): array|Node|int|null
            {
                $this->calls[] = 'leave ' . $node->getType();

                return $this->when === 'leave' && $node instanceof $this->class ? $this->result : null;
            }
        };
    }
}

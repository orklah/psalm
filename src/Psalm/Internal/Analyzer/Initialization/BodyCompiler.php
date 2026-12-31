<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Initialization;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;

use function count;
use function in_array;
use function is_array;
use function is_string;
use function strtolower;

/**
 * Turns the body of a method into what it does to the properties of `$this`, for ConstructorInterpreter
 *
 * An operation is a list whose first item is one of the constants below. A list of operations runs in order.
 *
 * @internal
 */
final class BodyCompiler
{
    /**
     * [ASSIGN, property, position, properties the value reads, whether the value reads a local variable, whether it
     * reads a static property]
     */
    public const ASSIGN = 0;
    /** [READ, property, position] */
    public const READ = 1;
    /** [SET, property]: where the operation runs, a condition shows that the property is set */
    public const SET = 2;
    /** [MAY_SET, property, whether it is a write, not a condition]: the property may be set after it */
    public const MAY_SET = 3;
    /** [CALL, method name, position, properties given as arguments (see args())] on `$this` */
    public const CALL = 4;
    /** [STATIC_CALL, class name, method name, position, properties given as arguments] */
    public const STATIC_CALL = 5;
    /** [BRANCH, list of operation lists], one of which runs */
    public const BRANCH = 6;
    /** [LOOP, operations] */
    public const LOOP = 7;
    /** [SWITCH, list of [operations of the condition, operations], whether it has a default] */
    public const SWITCH = 8;
    /** [TRY, operations, list of operation lists of the catches, operations of the finally or null] */
    public const TRY = 9;
    /** [CLOSURE, operations] */
    public const CLOSURE = 10;
    /** [RETURN] */
    public const RETURN = 11;
    /** [THROW] */
    public const THROW = 12;
    /** [BREAK] */
    public const BREAK = 13;
    /** [CONTINUE] */
    public const CONTINUE = 14;
    /** [UNKNOWN, reason]: anything may happen */
    public const UNKNOWN = 15;
    /** [DYNAMIC_READ, position] */
    public const DYNAMIC_READ = 16;
    /** [DYNAMIC_WRITE, position] */
    public const DYNAMIC_WRITE = 17;
    /** [FUNCTION_CALL, function name, name without its namespace, properties given as arguments] */
    public const FUNCTION_CALL = 18;
    /** [NOT_SET, property]: where the operation runs, isset() shows that the property is not set */
    public const NOT_SET = 19;
    /** [UNSET, property] */
    public const UNSET = 20;
    /** [INSTANCE_BRANCH, class name, operations if $this is an instance of it, operations if it is not] */
    public const INSTANCE_BRANCH = 21;
    /** [READ_UNDER_ISSET, property]: isset() and the like read something in the value of the property */
    public const READ_UNDER_ISSET = 22;
    /** [CALLABLE, method name]: `[$this, 'method']` */
    public const CALLABLE = 23;

    /** The operations whose second item is the name of a property */
    public const OF_A_PROPERTY = [
        self::ASSIGN => true,
        self::READ => true,
        self::SET => true,
        self::MAY_SET => true,
        self::NOT_SET => true,
        self::UNSET => true,
        self::READ_UNDER_ISSET => true,
    ];

    /** @var list<array<int, mixed>> */
    private array $ops = [];

    /** Whether a variable of the body holds `$this` too */
    private bool $has_alias = false;

    private function __construct()
    {
    }

    /**
     * @param array<Node> $stmts
     * @return list<array<int, mixed>>
     */
    public static function compile(array $stmts): array
    {
        $compiler = new self();
        $compiler->has_alias = (new NodeFinder())->findFirst(
            $stmts,
            static fn(Node $node): bool => $node instanceof Expr\Assign
                && self::isThis($node->expr)
                && $node->var instanceof Expr\Variable,
        ) !== null;
        $compiler->nodes($stmts);

        return $compiler->ops;
    }

    /**
     * @param callable(): void $compile
     * @return list<array<int, mixed>>
     */
    private function sub(callable $compile): array
    {
        $ops = $this->ops;
        $this->ops = [];
        $compile();
        $sub_ops = $this->ops;
        $this->ops = $ops;

        return $sub_ops;
    }

    /** @param array<Node|null> $nodes */
    private function nodes(array $nodes): void
    {
        foreach ($nodes as $node) {
            if ($node !== null) {
                $this->node($node);
            }
        }
    }

    private function unknown(string $reason): void
    {
        $this->ops[] = [self::UNKNOWN, $reason];
    }

    private static function isThis(?Node $node): bool
    {
        return $node instanceof Expr\Variable && $node->name === 'this';
    }

    /** The name of the property, if the expression is one of `$this` with a name in the code */
    private static function thisProperty(?Node $node): ?string
    {
        return ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch)
            && self::isThis($node->var)
            && $node->name instanceof Identifier
                ? $node->name->name
                : null;
    }

    private function node(Node $node): void
    {
        if ($node instanceof Stmt) {
            $this->stmt($node);
        } elseif ($node instanceof Expr) {
            $this->expr($node);
        } elseif (!$node instanceof Name && !$node instanceof Identifier && !$node instanceof Node\ComplexType) {
            $this->children($node);
        }
    }

    private function children(Node $node): void
    {
        foreach ($node->getSubNodeNames() as $name) {
            /** @psalm-suppress MixedAssignment */
            $sub_node = $node->$name;

            if ($sub_node instanceof Node) {
                $this->node($sub_node);
            } elseif (is_array($sub_node)) {
                foreach ($sub_node as $item) {
                    if ($item instanceof Node) {
                        $this->node($item);
                    }
                }
            }
        }
    }

    private function stmt(Stmt $stmt): void
    {
        if ($stmt instanceof Stmt\Expression) {
            $this->expr($stmt->expr);
        } elseif ($stmt instanceof Stmt\Return_) {
            if ($stmt->expr !== null) {
                $this->expr($stmt->expr);
            }

            $this->ops[] = [self::RETURN];
        } elseif ($stmt instanceof Stmt\If_) {
            $this->ifs([[$stmt->cond, $stmt->stmts], ...self::elseIfs($stmt)], $stmt->else?->stmts ?? []);
        } elseif ($stmt instanceof Stmt\While_) {
            $this->ops[] = [self::LOOP, $this->sub(function () use ($stmt): void {
                $this->expr($stmt->cond);
                $this->assume($stmt->cond, true);
                $this->nodes($stmt->stmts);
            })];
            $this->mayBeSetBy($stmt->cond);
        } elseif ($stmt instanceof Stmt\Do_) {
            $this->ops[] = [self::LOOP, $this->sub(function () use ($stmt): void {
                $this->nodes($stmt->stmts);
                $this->expr($stmt->cond);
            })];
            $this->mayBeSetBy($stmt->cond);
        } elseif ($stmt instanceof Stmt\For_) {
            $this->nodes($stmt->init);
            $this->ops[] = [self::LOOP, $this->sub(function () use ($stmt): void {
                $this->nodes($stmt->cond);
                $this->nodes($stmt->stmts);
                $this->nodes($stmt->loop);
            })];

            foreach ($stmt->cond as $cond) {
                $this->mayBeSetBy($cond);
            }
        } elseif ($stmt instanceof Stmt\Foreach_) {
            if ($stmt->byRef) {
                $this->writeTarget($stmt->expr);
            } else {
                $this->expr($stmt->expr);
            }

            $this->ops[] = [self::LOOP, $this->sub(function () use ($stmt): void {
                if ($stmt->keyVar !== null) {
                    $this->writeTarget($stmt->keyVar);
                }

                $this->writeTarget($stmt->valueVar);
                $this->nodes($stmt->stmts);
            })];
        } elseif ($stmt instanceof Stmt\Switch_) {
            $this->expr($stmt->cond);
            $cases = [];
            $has_default = false;

            foreach ($stmt->cases as $case) {
                $has_default = $has_default || $case->cond === null;
                $cases[] = [
                    $this->sub(function () use ($case): void {
                        if ($case->cond !== null) {
                            $this->expr($case->cond);
                        }
                    }),
                    $this->sub(fn() => $this->nodes($case->stmts)),
                ];
            }

            $this->ops[] = [self::SWITCH, $cases, $has_default];
        } elseif ($stmt instanceof Stmt\TryCatch) {
            $catches = [];

            foreach ($stmt->catches as $catch) {
                $catches[] = $this->sub(fn() => $this->nodes($catch->stmts));
            }

            $this->ops[] = [
                self::TRY,
                $this->sub(fn() => $this->nodes($stmt->stmts)),
                $catches,
                $stmt->finally !== null ? $this->sub(fn() => $this->nodes($stmt->finally->stmts)) : null,
            ];
        } elseif ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
            if ($stmt->num !== null) {
                $this->unknown('break n');
            } else {
                $this->ops[] = [$stmt instanceof Stmt\Break_ ? self::BREAK : self::CONTINUE];
            }
        } elseif ($stmt instanceof Stmt\Unset_) {
            foreach ($stmt->vars as $var) {
                if (($property = self::thisProperty($var)) !== null) {
                    $this->ops[] = [self::UNSET, $property];
                } elseif (self::isThis($var)) {
                    $this->unknown('unset');
                } elseif ($var instanceof Expr\PropertyFetch && self::isThis($var->var)) {
                    $this->unknown('unset');
                } else {
                    $this->writeTarget($var);
                }
            }
        } elseif ($stmt instanceof Stmt\Goto_ || $stmt instanceof Stmt\Label) {
            $this->unknown('goto');
        } elseif ($stmt instanceof Stmt\ClassLike || $stmt instanceof Stmt\Function_) {
            // another scope
            return;
        } elseif ($stmt instanceof Stmt\Static_ || $stmt instanceof Stmt\Global_) {
            foreach ($stmt->vars as $var) {
                $var = $var instanceof Node\StaticVar ? $var->var : $var;

                if (!$var instanceof Expr\Variable || !is_string($var->name)) {
                    $this->unknown('variable variable');
                }
            }
        } else {
            $this->children($stmt);
        }
    }

    /** @return list<array{Expr, array<Stmt>}> */
    private static function elseIfs(Stmt\If_ $stmt): array
    {
        $else_ifs = [];

        foreach ($stmt->elseifs as $else_if) {
            $else_ifs[] = [$else_if->cond, $else_if->stmts];
        }

        return $else_ifs;
    }

    /**
     * @param non-empty-list<array{Expr, array<Stmt>}> $ifs
     * @param array<Stmt> $else
     */
    private function ifs(array $ifs, array $else): void
    {
        [$cond, $stmts] = $ifs[0];
        unset($ifs[0]);
        $ifs = [...$ifs];

        $this->expr($cond);
        $branches = [
            $this->sub(function () use ($cond, $stmts): void {
                $this->assume($cond, true, true);
                $this->nodes($stmts);
            }),
            $this->sub(function () use ($cond, $ifs, $else): void {
                $this->assume($cond, false, true);

                if ($ifs !== []) {
                    $this->ifs($ifs, $else);
                } else {
                    $this->nodes($else);
                }
            }),
        ];

        $negated = $cond instanceof Expr\BooleanNot;
        $instanceof = $negated ? $cond->expr : $cond;

        if ($instanceof instanceof Expr\Instanceof_
            && self::isThis($instanceof->expr)
            && $instanceof->class instanceof Name
            && !$instanceof->class->isSpecialClassName()
        ) {
            $this->ops[] = [
                self::INSTANCE_BRANCH,
                $instanceof->class->getAttribute('resolvedName') ?? $instanceof->class->toString(),
                $branches[$negated ? 1 : 0],
                $branches[$negated ? 0 : 1],
            ];

            return;
        }

        $this->ops[] = [
            self::BRANCH,
            $branches,
        ];
    }

    /**
     * What the condition says of the properties where it is $truth
     */
    private function assume(Expr $cond, bool $truth, bool $in_if = false): void
    {
        if ($cond instanceof Expr\BooleanNot) {
            $this->assume($cond->expr, !$truth, $in_if);
        } elseif ($cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\LogicalAnd) {
            if ($truth) {
                $this->assume($cond->left, true);
                $this->assume($cond->right, true);
            } else {
                $this->mayBeSetBy($cond);
            }
        } elseif ($cond instanceof Expr\BinaryOp\BooleanOr || $cond instanceof Expr\BinaryOp\LogicalOr) {
            if (!$truth) {
                $this->assume($cond->left, false, $in_if);
                $this->assume($cond->right, false, $in_if);
            } else {
                $this->mayBeSetBy($cond);
            }
        } elseif ($cond instanceof Expr\Isset_) {
            if (!$truth) {
                if ($in_if && count($cond->vars) === 1 && ($property = self::thisProperty($cond->vars[0])) !== null) {
                    $this->ops[] = [self::NOT_SET, $property];
                } else {
                    $this->mayBeSetBy($cond);
                }

                return;
            }

            foreach ($cond->vars as $var) {
                $property = self::thisProperty($var);

                if ($property !== null) {
                    $this->ops[] = [self::SET, $property];
                } else {
                    $this->mayBeSetBy($var);
                }
            }
        } elseif ($cond instanceof Expr\Empty_) {
            $property = self::thisProperty($cond->expr);

            if ($truth) {
                $this->mayBeSetBy($cond->expr);
            } elseif ($property !== null) {
                $this->ops[] = [self::SET, $property];
            } else {
                $this->mayBeSetBy($cond->expr);
            }
        } elseif (($property = self::thisProperty($cond)) !== null) {
            $this->ops[] = [$truth ? self::SET : self::MAY_SET, $property, false];
        } else {
            $this->mayBeSetBy($cond);
        }
    }

    private function mayBeSetBy(Expr $cond): void
    {
        foreach (self::propertiesIn($cond) as $property) {
            $this->ops[] = [self::MAY_SET, $property, false];
        }
    }

    /** @return list<string> */
    private static function propertiesIn(Expr $expr): array
    {
        $properties = [];

        foreach ((new NodeFinder())->findInstanceOf([$expr], Expr\PropertyFetch::class) as $fetch) {
            $property = self::thisProperty($fetch);

            if ($property !== null) {
                $properties[] = $property;
            }
        }

        return $properties;
    }

    /**
     * An expression under isset(), empty() or on the left of `??`: a property that is not set is not an issue
     */
    private function issetExpr(Expr $expr): void
    {
        if (self::thisProperty($expr) !== null) {
            return;
        }

        if ($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch) {
            if (self::isThis($expr->var)) {
                $this->node($expr->name);

                return;
            }

            $this->issetContainer($expr->var);
            $this->node($expr->name);
        } elseif ($expr instanceof Expr\ArrayDimFetch) {
            $this->issetContainer($expr->var);

            if ($expr->dim !== null) {
                $this->expr($expr->dim);
            }
        } else {
            $this->expr($expr);
        }
    }

    private function issetContainer(Expr $expr): void
    {
        if (($property = self::thisProperty($expr)) !== null) {
            $this->ops[] = [self::READ_UNDER_ISSET, $property];
        } else {
            $this->issetExpr($expr);
        }
    }

    /**
     * An expression something is written to in another way than by `=`
     */
    private function writeTarget(Expr $expr): void
    {
        if (($property = self::thisProperty($expr)) !== null) {
            $this->ops[] = [self::MAY_SET, $property, true];
        } elseif ($expr instanceof Expr\ArrayDimFetch) {
            $property = self::thisProperty($expr->var);

            if ($property !== null) {
                $this->ops[] = [self::READ, $property, $expr->var->getStartFilePos()];
                $this->ops[] = [self::MAY_SET, $property, true];
            } else {
                $this->writeTarget($expr->var);
            }

            if ($expr->dim !== null) {
                $this->expr($expr->dim);
            }
        } elseif ($expr instanceof Expr\List_ || $expr instanceof Expr\Array_) {
            foreach ($expr->items as $item) {
                if ($item !== null) {
                    if ($item->key !== null) {
                        $this->expr($item->key);
                    }

                    $this->writeTarget($item->value);
                }
            }
        } elseif ($expr instanceof Expr\PropertyFetch && self::isThis($expr->var)) {
            $this->node($expr->name);
            $this->ops[] = [self::DYNAMIC_WRITE, $expr->getStartFilePos()];
        } elseif ($this->has_alias
            && $expr instanceof Expr\PropertyFetch
            && $expr->var instanceof Expr\Variable
        ) {
            if ($expr->name instanceof Identifier) {
                $this->ops[] = [self::MAY_SET, $expr->name->name, true];
            } else {
                $this->unknown('dynamic property');
            }
        } elseif ($expr instanceof Expr\Variable) {
            if (!is_string($expr->name) || $expr->name === 'this') {
                $this->unknown('variable variable');
            }
        } else {
            $this->children($expr);
        }
    }

    /**
     * @param array<Node\Arg|Node\VariadicPlaceholder> $args
     * @return list<array{string, int|string}> the properties that the callee may write by reference, or assert to be
     *                                         set, each with the position or the name of its argument (-1: unknown)
     */
    private function args(array $args): array
    {
        $properties = [];
        $has_unpacked = false;

        foreach ($args as $i => $arg) {
            if (!$arg instanceof Node\Arg) {
                continue;
            }

            $this->expr($arg->value);
            $has_unpacked = $has_unpacked || $arg->unpack;
            $written = $arg->value;

            while ($written instanceof Expr\ArrayDimFetch) {
                $written = $written->var;
            }

            if (($property = self::thisProperty($written)) !== null) {
                $properties[] = [$property, $has_unpacked ? -1 : ($arg->name?->name ?? (int) $i)];
            }
        }

        return $properties;
    }

    /** @param array<Node\Arg|Node\VariadicPlaceholder> $args */
    private function argsOfUnknownCallee(array $args): void
    {
        foreach ($this->args($args) as [$property]) {
            $this->ops[] = [self::MAY_SET, $property, true];
        }
    }

    private function expr(Expr $expr): void
    {
        if ($expr instanceof Expr\Variable) {
            if (!is_string($expr->name)) {
                $this->unknown('variable variable');
            }
        } elseif ($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch) {
            if (!self::isThis($expr->var)) {
                $this->expr($expr->var);
                $this->node($expr->name);
            } elseif ($expr->name instanceof Identifier) {
                $this->ops[] = [self::READ, $expr->name->name, $expr->getStartFilePos()];
            } else {
                $this->node($expr->name);
                $this->ops[] = [self::DYNAMIC_READ, $expr->getStartFilePos()];
            }
        } elseif ($expr instanceof Expr\Assign) {
            $this->assign($expr);
        } elseif ($expr instanceof Expr\AssignRef) {
            if (self::isThis($expr->expr)) {
                $this->unknown('alias of $this');
            }

            $this->writeTarget($expr->expr);
            $this->writeTarget($expr->var);
        } elseif ($expr instanceof Expr\AssignOp\Coalesce) {
            $property = self::thisProperty($expr->var);
            $this->issetExpr($expr->var);
            $this->ops[] = [
                self::BRANCH,
                [
                    $property !== null ? [[self::SET, $property]] : [],
                    $this->sub(function () use ($expr, $property): void {
                        $this->expr($expr->expr);

                        if ($property !== null) {
                            $this->assignment($property, $expr->var, $expr->expr);
                        } else {
                            $this->writeTarget($expr->var);
                        }
                    }),
                ],
            ];
        } elseif ($expr instanceof Expr\AssignOp) {
            $this->expr($expr->var);
            $this->expr($expr->expr);
            $this->writeTarget($expr->var);
        } elseif ($expr instanceof Expr\PreInc
            || $expr instanceof Expr\PreDec
            || $expr instanceof Expr\PostInc
            || $expr instanceof Expr\PostDec
        ) {
            $this->expr($expr->var);
            $this->writeTarget($expr->var);
        } elseif ($expr instanceof Expr\Isset_) {
            foreach ($expr->vars as $var) {
                $this->issetExpr($var);
            }
        } elseif ($expr instanceof Expr\Empty_) {
            $this->issetExpr($expr->expr);
        } elseif ($expr instanceof Expr\BinaryOp\Coalesce) {
            $this->issetExpr($expr->left);
            $this->ops[] = [self::BRANCH, [[], $this->sub(fn() => $this->expr($expr->right))]];
        } elseif ($expr instanceof Expr\BinaryOp\BooleanAnd || $expr instanceof Expr\BinaryOp\LogicalAnd) {
            $this->shortCircuit($expr->left, $expr->right, true);
        } elseif ($expr instanceof Expr\BinaryOp\BooleanOr || $expr instanceof Expr\BinaryOp\LogicalOr) {
            $this->shortCircuit($expr->left, $expr->right, false);
        } elseif ($expr instanceof Expr\Ternary) {
            $this->expr($expr->cond);
            $this->ops[] = [
                self::BRANCH,
                [
                    $this->sub(function () use ($expr): void {
                        $this->assume($expr->cond, true);

                        if ($expr->if !== null) {
                            $this->expr($expr->if);
                        }
                    }),
                    $this->sub(function () use ($expr): void {
                        $this->assume($expr->cond, false);
                        $this->expr($expr->else);
                    }),
                ],
            ];
        } elseif ($expr instanceof Expr\Match_) {
            $this->expr($expr->cond);
            $arms = [];

            foreach ($expr->arms as $arm) {
                $arms[] = $this->sub(function () use ($arm): void {
                    $this->nodes($arm->conds ?? []);
                    $this->expr($arm->body);
                });
            }

            $this->ops[] = [self::BRANCH, $arms];
        } elseif ($expr instanceof Expr\Throw_) {
            $this->expr($expr->expr);
            $this->ops[] = [self::THROW];
        } elseif ($expr instanceof Expr\Exit_) {
            if ($expr->expr !== null) {
                $this->expr($expr->expr);
            }

            $this->ops[] = [self::THROW];
        } elseif ($expr instanceof Expr\Include_ || $expr instanceof Expr\Eval_) {
            $this->unknown('include');
        } elseif ($expr instanceof Expr\Closure) {
            $this->ops[] = [self::CLOSURE, $this->sub(fn() => $this->nodes($expr->stmts))];
        } elseif ($expr instanceof Expr\ArrowFunction) {
            $this->ops[] = [self::CLOSURE, $this->sub(fn() => $this->expr($expr->expr))];
        } elseif ($expr instanceof Expr\MethodCall || $expr instanceof Expr\NullsafeMethodCall) {
            if (!self::isThis($expr->var)) {
                $this->expr($expr->var);
                $this->node($expr->name);
                $this->argsOfUnknownCallee($expr->args);
            } elseif ($expr->name instanceof Identifier && $expr instanceof Expr\MethodCall) {
                $properties = $this->args($expr->args);
                $this->ops[] = [self::CALL, $expr->name->name, $expr->getStartFilePos(), $properties];
            } else {
                $this->unknown('dynamic method');
            }
        } elseif ($expr instanceof Expr\StaticCall) {
            if (!$expr->class instanceof Name) {
                if (self::isThis($expr->class)) {
                    $this->unknown('$this::');
                }

                $this->expr($expr->class);
                $this->node($expr->name);
                $this->argsOfUnknownCallee($expr->args);
            } elseif (!$expr->name instanceof Identifier) {
                $this->unknown('dynamic method');
            } else {
                $properties = $this->args($expr->args);
                /** @var string|null $resolved_name */
                $resolved_name = $expr->class->getAttribute('resolvedName');
                $this->ops[] = [
                    self::STATIC_CALL,
                    $expr->class->isSpecialClassName()
                        ? $expr->class->toLowerString()
                        : ($resolved_name ?? $expr->class->toString()),
                    $expr->name->name,
                    $expr->getStartFilePos(),
                    $properties,
                ];
            }
        } elseif ($expr instanceof Expr\FuncCall) {
            if ((new NodeFinder())->findFirst(
                [$expr->name, ...($expr->name instanceof Name
                    && in_array($expr->name->toLowerString(), ['call_user_func', 'call_user_func_array'], true)
                        ? $expr->args
                        : [])],
                static fn(Node $node): bool => $node instanceof Expr\Array_
                    && self::isThis(($node->items[0] ?? null)?->value),
            ) !== null) {
                $this->unknown('callable of $this');
            }

            $this->node($expr->name);

            if (!$expr->name instanceof Name) {
                $this->argsOfUnknownCallee($expr->args);
            } else {
                $properties = $this->args($expr->args);
                /** @var string $name */
                $name = $expr->name->getAttribute('resolvedName') ?? $expr->name->toString();
                $short_name = $expr->name->toLowerString();

                if (in_array($short_name, ['extract', 'parse_str'], true)) {
                    $this->unknown($short_name);
                }

                if ($short_name === 'assert') {
                    foreach ($expr->args as $arg) {
                        if ($arg instanceof Node\Arg) {
                            $this->mayBeSetBy($arg->value);
                        }
                    }
                } else {
                    $this->ops[] = [self::FUNCTION_CALL, strtolower($name), $short_name, $properties];
                }
            }
        } elseif ($expr instanceof Expr\New_) {
            if ($expr->class instanceof Expr) {
                $this->expr($expr->class);
            }

            $this->argsOfUnknownCallee($expr->args);
        } elseif ($expr instanceof Expr\Array_) {
            $method_name = ($expr->items[1] ?? null)?->value;

            if ($method_name instanceof Node\Scalar\String_ && self::isThis($expr->items[0]->value ?? null)) {
                $this->ops[] = [self::CALLABLE, $method_name->value];
            }

            foreach ($expr->items as $item) {
                if ($item->key !== null) {
                    $this->expr($item->key);
                }

                if (!$item->byRef) {
                    $this->expr($item->value);
                } elseif (self::isThis($item->value)) {
                    $this->unknown('reference to $this');
                } else {
                    $this->writeTarget($item->value);
                }
            }
        } else {
            $this->children($expr);
        }
    }

    private function shortCircuit(Expr $left, Expr $right, bool $and): void
    {
        $this->expr($left);
        $right_ops = $this->sub(function () use ($left, $right, $and): void {
            $this->assume($left, $and);
            $this->expr($right);
        });

        if ($right_ops !== []) {
            $this->ops[] = [self::BRANCH, [$right_ops, []]];
        }
    }

    private function assign(Expr\Assign $expr): void
    {
        $property = self::thisProperty($expr->var);

        if ($property !== null) {
            $this->expr($expr->expr);
            $this->assignment($property, $expr->var, $expr->expr);

            return;
        }

        $this->expr($expr->expr);
        $this->writeTarget($expr->var);
    }

    private function assignment(string $property, Expr $var, Expr $value): void
    {
        $this->ops[] = [
            self::ASSIGN,
            $property,
            $var->getStartFilePos(),
            self::propertiesIn($value),
            (new NodeFinder())->findFirst(
                [$value],
                static fn(Node $node): bool => $node instanceof Expr\Variable && $node->name !== 'this',
            ) !== null,
            // it may not be set either
            (new NodeFinder())->findFirstInstanceOf([$value], Expr\StaticPropertyFetch::class) !== null,
        ];
    }
}

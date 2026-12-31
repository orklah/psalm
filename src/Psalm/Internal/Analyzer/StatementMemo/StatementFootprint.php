<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\StatementMemo;

use PhpParser\Node;

use function in_array;
use function is_array;
use function is_string;
use function preg_match_all;
use function spl_object_id;
use function str_contains;
use function strtolower;

/**
 * What a statement and the ones in its blocks name and do, read from their code
 *
 * @internal
 */
final class StatementFootprint
{
    private const DYNAMIC_FUNCTIONS = [
        'compact',
        'extract',
        'get_defined_vars',
        'parse_str',
        'mb_parse_str',
        'func_get_args',
        'func_get_arg',
    ];

    /** The functions that may use properties they don't name */
    private const PROPERTY_FUNCTIONS = [
        'property_exists',
        'get_object_vars',
        'method_exists',
        'call_user_func',
        'call_user_func_array',
    ];

    /**
     * The statements in its blocks, analysed one by one
     *
     * @var list<Node\Stmt>
     */
    public array $nested = [];

    /**
     * Its expressions, without the ones of the statements in its blocks
     *
     * @var list<Node\Expr>
     */
    public array $exprs = [];

    /**
     * The variables named in it, in its comments and in its closures too
     *
     * @var array<string, true>
     */
    public array $var_ids = ['$this' => true];

    /**
     * The properties and methods named in it, in its comments too
     *
     * @var array<string, true>
     */
    public array $property_names = [];

    /** Whether it may use properties it doesn't name */
    public bool $needs_all_properties = false;

    /**
     * The variable it assigns whatever the variable held: `$a = foo($b);`
     */
    public readonly ?string $overwritten_var_id;

    /** Whether it may use or define variables it doesn't name, or declares something */
    public bool $is_dynamic = false;

    public bool $has_try = false;

    public bool $has_return = false;

    /** Whether it has a loop, closures included, once looked for */
    public ?bool $has_loop = null;

    /**
     * The breaks and continues in it that go out of it, by object id, with how many loops and switches around it
     * they leave
     *
     * @var array<int, int>
     */
    public array $jumps = [];

    /** Whether one of these goes out of a loop, switch or try in the statement too */
    public bool $jumps_through_blocks = false;

    public function __construct(public readonly Node\Stmt $stmt)
    {
        $overwritten_var_id = null;

        if ($stmt instanceof Node\Stmt\Expression
            && $stmt->expr instanceof Node\Expr\Assign
            && $stmt->expr->var instanceof Node\Expr\Variable
            && is_string($stmt->expr->var->name)
            && $stmt->expr->var->name !== 'this'
        ) {
            $this->addNode($stmt->expr->expr, true);
            $var_id = '$' . $stmt->expr->var->name;

            if (!isset($this->var_ids[$var_id]) && !$this->needs_all_properties) {
                $overwritten_var_id = $var_id;
            }

            $this->exprs = [];
        }

        $this->overwritten_var_id = $overwritten_var_id;
        $this->addNode($stmt, false);
    }

    public function addNested(self $nested): void
    {
        $this->var_ids += $nested->var_ids;
        $this->property_names += $nested->property_names;
        $this->needs_all_properties = $this->needs_all_properties || $nested->needs_all_properties;
        $this->is_dynamic = $this->is_dynamic || $nested->is_dynamic;
        $this->has_try = $this->has_try || $nested->has_try;
        $this->has_return = $this->has_return || $nested->has_return;
        $this->jumps_through_blocks = $this->jumps_through_blocks || $nested->jumps_through_blocks;

        $is_target = $this->stmt instanceof Node\Stmt\Switch_
            || $this->stmt instanceof Node\Stmt\For_
            || $this->stmt instanceof Node\Stmt\Foreach_
            || $this->stmt instanceof Node\Stmt\While_
            || $this->stmt instanceof Node\Stmt\Do_;

        foreach ($nested->jumps as $id => $levels) {
            if ($is_target && --$levels === 0) {
                continue;
            }

            $this->jumps[$id] = $levels;

            if ($is_target || $this->stmt instanceof Node\Stmt\TryCatch) {
                $this->jumps_through_blocks = true;
            }
        }
    }

    /**
     * @param bool $in_expr whether the node is in an expression: the statements of a closure are part of it
     */
    private function addNode(Node $node, bool $in_expr): void
    {
        foreach ($node->getComments() as $comment) {
            $text = $comment->getText();

            if (str_contains($text, '$') && preg_match_all('/\$\w+/', $text, $matches)) {
                foreach ($matches[0] as $var_id) {
                    $this->var_ids[$var_id] = true;
                }
            }

            if (preg_match_all('/(?:->|::\$?)(\w+)/', $text, $matches)) {
                foreach ($matches[1] as $name) {
                    $this->property_names[strtolower($name)] = true;
                }
            }

            if (str_contains($text, '@psalm-scope-this')) {
                $this->is_dynamic = true;
            }
        }

        if ($node instanceof Node\Expr) {
            $in_expr = true;
            $this->exprs[] = $node;

            if ($node instanceof Node\Expr\Variable) {
                if (!is_string($node->name)) {
                    $this->is_dynamic = true;
                } else {
                    $this->var_ids['$' . $node->name] = true;

                    return;
                }
            } elseif ($node instanceof Node\Expr\Include_ || $node instanceof Node\Expr\Eval_) {
                $this->is_dynamic = true;
            } elseif ($node instanceof Node\Expr\FuncCall
                && $node->name instanceof Node\Name
                && in_array(strtolower($node->name->getLast()), self::DYNAMIC_FUNCTIONS, true)
            ) {
                $this->is_dynamic = true;
            } elseif ($node instanceof Node\Expr\FuncCall
                && (!$node->name instanceof Node\Name
                    || in_array(strtolower($node->name->getLast()), self::PROPERTY_FUNCTIONS, true))
            ) {
                $this->needs_all_properties = true;
            } elseif ($node instanceof Node\Expr\PropertyFetch
                || $node instanceof Node\Expr\NullsafePropertyFetch
                || $node instanceof Node\Expr\StaticPropertyFetch
                || $node instanceof Node\Expr\MethodCall
                || $node instanceof Node\Expr\NullsafeMethodCall
                || $node instanceof Node\Expr\StaticCall
            ) {
                if ($node->name instanceof Node\Expr) {
                    $this->needs_all_properties = true;
                } else {
                    $this->property_names[strtolower($node->name->toString())] = true;
                }
            } elseif ($node instanceof Node\Expr\Closure || $node instanceof Node\Expr\ArrowFunction) {
                $this->needs_all_properties = true;
            }
        } elseif ($node instanceof Node\ClosureUse) {
            $this->is_dynamic = $this->is_dynamic || $node->byRef;
        } elseif ($node instanceof Node\Stmt && !$in_expr) {
            $this->addStatement($node);
        }

        foreach ($node->getSubNodeNames() as $name) {
            /** @var mixed $sub_node */
            $sub_node = $node->{$name};

            if ($sub_node instanceof Node) {
                $this->addSubNode($sub_node, $in_expr);
            } elseif (is_array($sub_node)) {
                foreach ($sub_node as $item) {
                    if ($item instanceof Node) {
                        $this->addSubNode($item, $in_expr);
                    }
                }
            }
        }
    }

    private function addSubNode(Node $node, bool $in_expr): void
    {
        if (!$in_expr
            && $node instanceof Node\Stmt
            && !$node instanceof Node\Stmt\ElseIf_
            && !$node instanceof Node\Stmt\Else_
            && !$node instanceof Node\Stmt\Case_
            && !$node instanceof Node\Stmt\Catch_
            && !$node instanceof Node\Stmt\Finally_
        ) {
            $this->nested[] = $node;
        } else {
            $this->addNode($node, $in_expr);
        }
    }

    private function addStatement(Node\Stmt $stmt): void
    {
        if ($stmt instanceof Node\Stmt\Break_ || $stmt instanceof Node\Stmt\Continue_) {
            if ($stmt->num === null || $stmt->num instanceof Node\Scalar\Int_) {
                $this->jumps[spl_object_id($stmt)] = $stmt->num->value ?? 1;
            } else {
                $this->is_dynamic = true;
            }
        } elseif ($stmt instanceof Node\Stmt\Return_) {
            $this->has_return = true;
        } elseif ($stmt instanceof Node\Stmt\TryCatch) {
            $this->has_try = true;
        } elseif ($stmt instanceof Node\Stmt\Goto_
            || $stmt instanceof Node\Stmt\Label
            || $stmt instanceof Node\Stmt\Function_
            || $stmt instanceof Node\Stmt\ClassLike
            || $stmt instanceof Node\Stmt\Global_
            || $stmt instanceof Node\Stmt\Static_
            || $stmt instanceof Node\Stmt\Const_
            || $stmt instanceof Node\Stmt\Declare_
            || $stmt instanceof Node\Stmt\Namespace_
            || $stmt instanceof Node\Stmt\Property
            || $stmt instanceof Node\Stmt\ClassConst
            || $stmt instanceof Node\Stmt\HaltCompiler
        ) {
            $this->is_dynamic = true;
        }
    }
}

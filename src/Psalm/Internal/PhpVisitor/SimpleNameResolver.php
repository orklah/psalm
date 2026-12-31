<?php

declare(strict_types=1);

// based on PhpParser's builtin one

namespace Psalm\Internal\PhpVisitor;

use Override;
use PhpParser;
use PhpParser\ErrorHandler;
use PhpParser\NameContext;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt;
use PhpParser\Node\UnionType;
use PhpParser\NodeVisitorAbstract;
use Psalm\Internal\Parser\NodeChildren;

use function in_array;
use function is_array;
use function is_object;
use function is_string;
use function str_starts_with;

/**
 * @internal
 */
final class SimpleNameResolver extends NodeVisitorAbstract
{
    /** The magic methods Psalm finds by the names of their nodes */
    private const MAGIC_METHODS = [
        '__construct' => '__construct',
        '__destruct' => '__destruct',
        '__tostring' => '__toString',
    ];

    private const DECLARATION = 1;
    private const CLASS_USE = 2;
    private const FUNCTION_CALL = 3;
    private const CONSTANT = 4;
    private const OTHER_CALL = 5;
    private const ATTRIBUTE = 6;

    /** What resolve() does with the nodes that hold names or arguments */
    private const ACTIONS = [
        Stmt\Namespace_::class => self::DECLARATION,
        Stmt\Use_::class => self::DECLARATION,
        Stmt\GroupUse::class => self::DECLARATION,
        Stmt\Class_::class => self::DECLARATION,
        Stmt\ClassMethod::class => self::DECLARATION,
        Stmt\Function_::class => self::DECLARATION,
        Expr\Closure::class => self::DECLARATION,
        Expr\ArrowFunction::class => self::DECLARATION,
        Stmt\Catch_::class => self::DECLARATION,
        Stmt\Trait_::class => self::DECLARATION,
        Stmt\TraitUse::class => self::DECLARATION,
        Expr\StaticCall::class => self::CLASS_USE,
        Expr\StaticPropertyFetch::class => self::CLASS_USE,
        Expr\ClassConstFetch::class => self::CLASS_USE,
        Expr\New_::class => self::CLASS_USE,
        Expr\Instanceof_::class => self::CLASS_USE,
        Expr\FuncCall::class => self::FUNCTION_CALL,
        Expr\ConstFetch::class => self::CONSTANT,
        Expr\MethodCall::class => self::OTHER_CALL,
        Expr\NullsafeMethodCall::class => self::OTHER_CALL,
        Node\Attribute::class => self::ATTRIBUTE,
    ];

    private readonly NameContext $nameContext;

    /**
     * What each name written since the last `namespace` or `use` stands for, by the kind of name: the attribute that
     * tells it and its value
     *
     * @var array<int, array<string, array{'resolvedName'|'namespacedName', string}>>
     */
    private array $resolved_names = [];

    private ?int $start_change = null;

    private ?int $end_change = null;

    /**
     * @param ErrorHandler $errorHandler Error handler
     * @param null|list<array{int, int, int, int, int}> $offset_map
     * @psalm-capabilities read-props
     */
    public function __construct(ErrorHandler $errorHandler, ?array $offset_map = null)
    {
        if ($offset_map) {
            foreach ($offset_map as [, , $b_s, $b_e]) {
                $this->start_change ??= $b_s;

                $this->end_change = $b_e;
            }
        }

        $this->nameContext = new NameContext($errorHandler);
    }

    #[Override]
    public function beforeTraverse(array $nodes): ?array
    {
        $this->nameContext->startNamespace();

        return null;
    }

    /**
     * Resolves the names of a whole file, and does the work of PartialApplicationVisitor in the same traversal
     *
     * @param list<Stmt> $stmts
     * @return list<Stmt>
     */
    public function resolve(array $stmts): array
    {
        $this->nameContext->startNamespace();
        $this->resolved_names = [];
        foreach ($stmts as $stmt) {
            $this->resolveNode($stmt);
        }

        return $stmts;
    }

    /**
     * @return Node the node, or the one replacing it
     */
    private function resolveNode(Node $node): Node
    {
        $class = $node::class;
        $action = self::ACTIONS[$class] ?? 0;
        if ($action === self::CLASS_USE) {
            /** @var Expr\StaticCall|Expr\StaticPropertyFetch|Expr\ClassConstFetch|Expr\New_|Expr\Instanceof_ $node */
            if ($node->class instanceof Name) {
                $node->class = $this->resolveClassName($node->class);
            }

            if ($node instanceof Expr\StaticCall && $node->name instanceof Identifier) {
                self::resolveMagicMethodName($node->name);
            }
        } elseif ($action === self::FUNCTION_CALL) {
            /** @var Expr\FuncCall $node */
            if ($node->name instanceof Name) {
                $node->name = $this->resolveName($node->name, Stmt\Use_::TYPE_FUNCTION);
            }
        } elseif ($action === self::CONSTANT) {
            $this->enterNode($node);

            return $node;
        } elseif ($action === self::DECLARATION) {
            $this->enterNode($node);
        }

        foreach (NodeChildren::$names[$class] ?? NodeChildren::getNames($node) as $name) {
            /** @var mixed */
            $child = $node->$name;
            if (is_object($child)) {
                if (isset(NodeChildren::LEAVES[$child::class])
                    || ($child instanceof Expr\Variable && is_string($child->name))
                ) {
                    continue;
                }

                /** @var Node $child */
                $resolved = $this->resolveNode($child);
                if ($resolved !== $child) {
                    $node->$name = $resolved;
                }
            } elseif (is_array($child)) {
                /** @var mixed $item */
                foreach ($child as $i => $item) {
                    if (!is_object($item) || isset(NodeChildren::LEAVES[$item::class])) {
                        continue;
                    }

                    /** @var Node $item */
                    $resolved = $this->resolveNode($item);
                    if ($resolved !== $item) {
                        $node->$name[$i] = $resolved;
                    }
                }
            }
        }

        if ($action === self::ATTRIBUTE
            || $action === self::OTHER_CALL
            || $action === self::FUNCTION_CALL
            || $node instanceof Expr\StaticCall
            || $node instanceof Expr\New_
        ) {
            /** @var Node\Attribute|Expr\CallLike $node */
            foreach ($node->args as $arg) {
                if (!$arg instanceof Node\Arg) {
                    return PartialApplicationVisitor::replace($node) ?? $node;
                }
            }
        }

        return $node;
    }

    #[Override]
    public function enterNode(Node $node): ?int
    {
        if ($node instanceof Stmt\Namespace_) {
            $this->resolved_names = [];
            $this->nameContext->startNamespace($node->name);
        } elseif ($node instanceof Stmt\Use_) {
            foreach ($node->uses as $use) {
                $this->addAlias($use, $node->type);
            }
        } elseif ($node instanceof Stmt\GroupUse) {
            foreach ($node->uses as $use) {
                $this->addAlias($use, $node->type, $node->prefix);
            }
        } elseif ($node instanceof Stmt\Class_) {
            if (null !== $node->extends) {
                $node->extends = $this->resolveClassName($node->extends);
            }
            foreach ($node->implements as &$interface) {
                $interface = $this->resolveClassName($interface);
            }
            unset($interface);
            $this->resolveAttrGroups($node);
            if (null !== $node->name) {
                $this->addNamespacedName($node);
            }
        }

        if ($node instanceof Stmt\ClassMethod) {
            self::resolveMagicMethodName($node->name);
        }

        if ($node instanceof Stmt\ClassMethod
            && $this->start_change
            && $this->end_change
        ) {
            /** @var array{startFilePos: int, endFilePos: int} */
            $attrs = $node->getAttributes();

            if ($cs = $node->getComments()) {
                $attrs['startFilePos'] = $cs[0]->getStartFilePos();
            }

            if ($attrs['endFilePos'] < $this->start_change
                || $attrs['startFilePos'] > $this->end_change
            ) {
                return PhpParser\NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }
        }

        if ($node instanceof Stmt\Function_
                  || $node instanceof Stmt\ClassMethod
                  || $node instanceof Expr\Closure
                  || $node instanceof Expr\ArrowFunction
        ) {
            $this->resolveSignature($node);
        } elseif ($node instanceof Expr\StaticCall
                  || $node instanceof Expr\StaticPropertyFetch
                  || $node instanceof Expr\ClassConstFetch
                  || $node instanceof Expr\New_
                  || $node instanceof Expr\Instanceof_
        ) {
            if ($node->class instanceof Name) {
                $node->class = $this->resolveClassName($node->class);
            }

            if ($node instanceof Expr\StaticCall && $node->name instanceof Identifier) {
                self::resolveMagicMethodName($node->name);
            }
        } elseif ($node instanceof Stmt\Catch_) {
            foreach ($node->types as &$type) {
                $type = $this->resolveClassName($type);
            }
            unset($type);
        } elseif ($node instanceof Expr\FuncCall) {
            if ($node->name instanceof Name) {
                $node->name = $this->resolveName($node->name, Stmt\Use_::TYPE_FUNCTION);
            }
        } elseif ($node instanceof Expr\ConstFetch) {
            // true, false and null are constants whatever their case, but `namespace\TRUE` is one of the namespace
            $name_lc = $node->name->toLowerString();
            if (in_array($name_lc, ['true', 'false', 'null'], true)
                && !$node->name instanceof Name\Relative
                && $node->name->toString() !== $name_lc
            ) {
                $node->name = $node->name instanceof Name\FullyQualified
                    ? new Name\FullyQualified($name_lc, $node->name->getAttributes())
                    : new Name($name_lc, $node->name->getAttributes());
            }

            $node->name = $this->resolveName($node->name, Stmt\Use_::TYPE_CONSTANT);
        } elseif ($node instanceof Stmt\Trait_) {
            $this->resolveTrait($node);
        } elseif ($node instanceof Stmt\TraitUse) {
            foreach ($node->traits as &$trait) {
                $trait = $this->resolveClassName($trait);
            }
            unset($trait);

            foreach ($node->adaptations as $adaptation) {
                if (null !== $adaptation->trait) {
                    $adaptation->trait = $this->resolveClassName($adaptation->trait);
                }

                if ($adaptation instanceof Stmt\TraitUseAdaptation\Precedence) {
                    foreach ($adaptation->insteadof as &$insteadof) {
                        $insteadof = $this->resolveClassName($insteadof);
                    }
                    unset($insteadof);
                }
            }
        }

        return null;
    }

    /**
     * @param Stmt\Use_::TYPE_* $type
     */
    private function addAlias(Node\UseItem $use, int $type, ?Name $prefix = null): void
    {
        // Add prefix for group uses
        $name = $prefix ? Name::concat($prefix, $use->name) : $use->name;
        // Type is determined either by individual element or whole use declaration
        $type |= $use->type;

        $this->resolved_names = [];
        $this->nameContext->addAlias(
            $name,
            (string) $use->getAlias(),
            $type,
            $use->getAttributes(),
        );
    }

    /**
     * @param Stmt\Function_|Stmt\ClassMethod|Expr\Closure|Expr\ArrowFunction $node
     */
    private function resolveSignature(PhpParser\NodeAbstract $node): void
    {
        foreach ($node->params as $param) {
            $param->type = $this->resolveType($param->type);
        }
        $node->returnType = $this->resolveType($node->returnType);
    }

    /**
     * @template T of Node|null
     * @param T $node
     * @return ($node is NullableType ? NullableType : ($node is Name ? Name : T))
     */
    private function resolveType(?Node $node): ?Node
    {
        if ($node instanceof NullableType) {
            $node->type = $this->resolveType($node->type);

            return $node;
        }
        if ($node instanceof UnionType || $node instanceof IntersectionType) {
            foreach ($node->types as &$type) {
                $type = $this->resolveType($type);
            }
            unset($type);

            return $node;
        }
        if ($node instanceof Name) {
            return $this->resolveClassName($node);
        }

        return $node;
    }

    /**
     * Resolve name, according to name resolver options.
     *
     * CAVE: Attribute values are of type `string`, this is
     * different to PhpParser's `NameResolver` using objects.
     *
     * @param Name $name Function or constant name to resolve
     * @param Stmt\Use_::TYPE_*  $type One of Stmt\Use_::TYPE_*
     * @return Name Resolved name, or original name with attribute
     */
    private function resolveName(Name $name, int $type): Name
    {
        $resolved = $name::class === Name::class ? $this->resolved_names[$type][$name->name] ?? null : null;
        if ($resolved === null) {
            $resolvedName = $this->nameContext->getResolvedName($name, $type);
            $resolved = $resolvedName !== null
                ? ['resolvedName', $resolvedName->toString()]
                : [
                    'namespacedName',
                    Name\FullyQualified::concat($this->nameContext->getNamespace(), $name)->toString(),
                ];
            if ($name::class === Name::class) {
                $this->resolved_names[$type][$name->name] = $resolved;
            }
        }

        $name->setAttribute($resolved[0], $resolved[1]);
        return $name;
    }

    private function resolveClassName(Name $name): Name
    {
        // self, parent and static are keywords, whatever their case
        if ($name->isUnqualified() && $name->isSpecialClassName()) {
            $name = new Name($name->toLowerString(), $name->getAttributes());
        }

        return $this->resolveName($name, Stmt\Use_::TYPE_NORMAL);
    }

    /**
     * The name the code gives the method, which `__FUNCTION__` and `__METHOD__` hold: the one of its node is
     * `__construct` for `__Construct`
     *
     * @psalm-capabilities read-props
     */
    public static function getWrittenMethodName(Stmt\ClassMethod $method): string
    {
        /** @var string */
        return $method->name->getAttribute('writtenName', $method->name->name);
    }

    /**
     * `__Construct` is the constructor too: method names are case-insensitive
     */
    private static function resolveMagicMethodName(Identifier $name): void
    {
        $magic_name = str_starts_with($name->name, '__')
            ? self::MAGIC_METHODS[$name->toLowerString()] ?? $name->name
            : $name->name;

        if ($magic_name !== $name->name) {
            $name->setAttribute('writtenName', $name->name);
            $name->name = $magic_name;
        }
    }

    private function addNamespacedName(Stmt\Class_ $node): void
    {
        $node->setAttribute('namespacedName', Name::concat(
            $this->nameContext->getNamespace(),
            (string)$node->name,
        ));
    }

    private function resolveAttrGroups(Stmt\Class_ $node): void
    {
        foreach ($node->attrGroups as $attrGroup) {
            foreach ($attrGroup->attrs as $attr) {
                $attr->name = $this->resolveClassName($attr->name);
            }
        }
    }

    private function resolveTrait(Stmt\Trait_ $node): void
    {
        $resolvedName = Name::concat($this->nameContext->getNamespace(), (string) $node->name);

        $node->setAttribute('resolvedName', $resolvedName->toString());
    }
}

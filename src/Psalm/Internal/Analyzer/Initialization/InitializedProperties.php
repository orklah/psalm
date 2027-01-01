<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Initialization;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ClassAnalyzer;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\Call\StaticCallAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeStorage;
use UnexpectedValueException;

use function array_intersect_key;
use function array_map;
use function array_pop;
use function count;
use function is_array;
use function is_string;
use function str_starts_with;
use function strtolower;

/**
 * Follows the code of a constructor, and of the methods it calls on `$this`, to know which properties it gives a value
 * on all its paths. It knows nothing of the types: a path that they would rule out counts.
 *
 * @internal
 * @psalm-type Set = array<string, true>
 */
final class InitializedProperties
{
    private const MAX_NODES = 100_000;

    /** @var array<lowercase-string, true> the methods called on `$this`, followed or not */
    public array $called = [];

    /** Whether the code does something that is not followed, or reads what only a complete pass reports */
    private bool $gives_up = false;

    private int $nodes = 0;

    /** @var array<string, true> the methods being followed */
    private array $running = [];

    /** The class the code that runs belongs to, and the class or trait that declares it */
    private string $self;
    private string $code_class;
    private bool $in_constructor = true;

    /** @var Set|null what is set at all the `return` of the method */
    private ?array $returns = null;

    /** @var Set|null what is set at all the `break` of the loop or the switch */
    private ?array $breaks = null;

    /** @param Set $initialized the properties that need no value */
    public function __construct(
        private readonly Codebase $codebase,
        private readonly ClassLikeStorage $class_storage,
        private readonly ?ClassLike $class,
        private readonly array $initialized,
        private readonly bool $follows_nonprivate,
    ) {
        $this->self = $this->code_class = $class_storage->name;
    }

    /** @return Set|null the properties set by the constructor, null if its code doesn't tell */
    public function find(): ?array
    {
        $constructor_id = $this->class_storage->appearing_method_ids['__construct'] ?? null;

        if ($constructor_id === null) {
            return null;
        }

        $set = $this->initialized;
        $ends = $this->follow($constructor_id, $set, true);

        if ($this->gives_up) {
            return null;
        }

        // no object is left without a value by a constructor that always throws
        return $ends ? $set : array_map(static fn(): bool => true, $this->class_storage->declaring_property_ids);
    }

    /**
     * @param Set|null $a
     * @param Set|null $b
     * @return Set|null
     * @psalm-pure
     */
    private static function meet(?array $a, ?array $b): ?array
    {
        return $a === null || $b === null ? $a ?? $b : array_intersect_key($a, $b);
    }

    /**
     * @param array<Node> $stmts
     * @param Set $set
     * @return Set|null null if the code after the statements isn't reached
     */
    private function run(array $stmts, array $set): ?array
    {
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Stmt\Return_) {
                if ($stmt->expr === null || $this->expr($stmt->expr, $set)) {
                    $this->returns = self::meet($this->returns, $set);
                }

                return null;
            }

            if ($stmt instanceof Stmt\Break_ || $stmt instanceof Stmt\Continue_) {
                $this->breaks = self::meet($this->breaks, $set);

                return null;
            }

            if ($stmt instanceof Stmt\If_) {
                $end = null;
                $goes_on = true;

                foreach ([$stmt, ...$stmt->elseifs] as $if) {
                    if (!$this->expr($if->cond, $set)) {
                        $goes_on = false;

                        break;
                    }

                    $then = $this->run($if->stmts, $set + self::proves($if->cond, true));
                    $end = self::meet($end, $then);

                    if ($this->isInstanceCheck($if->cond)) {
                        $goes_on = false;

                        break;
                    }

                    $set += self::proves($if->cond, false);
                }

                $set = $goes_on ? self::meet($end, $this->run($stmt->else?->stmts ?? [], $set)) : $end;
            } elseif ($stmt instanceof Stmt\Switch_) {
                $set = $this->expr($stmt->cond, $set) ? $this->runSwitch($stmt, $set) : null;
            } elseif ($stmt instanceof Stmt\TryCatch) {
                $end = $this->run($stmt->stmts, $set);

                foreach ($stmt->catches as $catch) {
                    $end = self::meet($end, $this->run($catch->stmts, $set));
                }

                $finally = $stmt->finally === null ? $set : $this->run($stmt->finally->stmts, $set);
                $set = $end === null || $finally === null ? null : $end + $finally;
            } elseif ($stmt instanceof Stmt\While_
                || $stmt instanceof Stmt\For_
                || $stmt instanceof Stmt\Foreach_
                || $stmt instanceof Stmt\Do_
            ) {
                $set = $this->runLoop($stmt, $set);
            } elseif ($stmt instanceof Stmt\Block) {
                $set = $this->run($stmt->stmts, $set);
            } elseif ($stmt instanceof Stmt\Unset_) {
                foreach ($stmt->vars as $var) {
                    $name = self::getPropertyName($var);

                    if ($name !== null && !isset($this->initialized[$name])) {
                        unset($set[$name]);
                    }
                }
            } elseif ($stmt instanceof Stmt\Goto_ || $stmt instanceof Stmt\Label) {
                $this->gives_up = true;
            } elseif (!$this->children($stmt, $set)) {
                return null;
            }

            if ($set === null || $this->gives_up) {
                return $set;
            }
        }

        return $set;
    }

    /**
     * @param Set $set
     * @return Set|null
     */
    private function runSwitch(Stmt\Switch_ $switch, array $set): ?array
    {
        $breaks = $this->breaks;
        $this->breaks = null;
        $end = null;
        $has_default = false;

        foreach ($switch->cases as $case) {
            $has_default = $has_default || $case->cond === null;
            $end = $this->run($case->stmts, self::meet($end, $set) ?? $set);
        }

        $end = self::meet($end, $this->breaks);
        $this->breaks = $breaks;

        return $has_default ? $end : self::meet($end, $set);
    }

    /**
     * @param Set $set
     * @return Set|null
     */
    private function runLoop(Stmt\While_|Stmt\For_|Stmt\Foreach_|Stmt\Do_ $loop, array $set): ?array
    {
        $start = match (true) {
            $loop instanceof Stmt\Foreach_ => [$loop->expr],
            $loop instanceof Stmt\For_ => [...$loop->init, ...$loop->cond],
            $loop instanceof Stmt\While_ => [$loop->cond],
            default => [],
        };

        foreach ($start as $expr) {
            if (!$this->expr($expr, $set)) {
                return null;
            }
        }

        $breaks = $this->breaks;
        $this->breaks = null;
        $end = $this->run($loop->stmts, $set);

        if ($loop instanceof Stmt\Do_) {
            $set = self::meet($end, $this->breaks);
        }

        $this->breaks = $breaks;

        return $set;
    }

    /**
     * The properties that a condition shows to be set
     *
     * @return Set
     */
    private static function proves(Expr $cond, bool $truth): array
    {
        if ($cond instanceof Expr\BooleanNot) {
            return self::proves($cond->expr, !$truth);
        }

        if ($cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\BooleanOr) {
            return $truth === $cond instanceof Expr\BinaryOp\BooleanAnd
                ? self::proves($cond->left, $truth) + self::proves($cond->right, $truth)
                : [];
        }

        $exprs = match (true) {
            $cond instanceof Expr\Isset_ => $truth ? $cond->vars : [],
            $cond instanceof Expr\Empty_ => $truth ? [] : [$cond->expr],
            $cond instanceof Expr\BinaryOp\Identical => $truth ? [] : self::getComparedWithNull($cond),
            $cond instanceof Expr\BinaryOp\NotIdentical => $truth ? self::getComparedWithNull($cond) : [],
            default => $truth ? [$cond] : [],
        };
        $set = [];

        foreach ($exprs as $expr) {
            $name = self::getPropertyName($expr);

            if ($name !== null) {
                $set[$name] = true;
            }
        }

        return $set;
    }

    /** Whether the condition is `$this instanceof X` with a parent or an interface of the class */
    private function isInstanceCheck(Expr $cond): bool
    {
        return $cond instanceof Expr\Instanceof_
            && $cond->class instanceof Name
            && self::isThis($cond->expr)
            && $this->codebase->classExtendsOrImplements(
                $this->class_storage->name,
                (string) ($cond->class->getAttribute('resolvedName') ?? $cond->class),
            );
    }

    /** @return list<Expr> */
    private static function getComparedWithNull(Expr\BinaryOp $comparison): array
    {
        $exprs = [];

        foreach ([[$comparison->left, $comparison->right], [$comparison->right, $comparison->left]] as [$a, $b]) {
            if ($a instanceof Expr\ConstFetch && $a->name->toLowerString() === 'null') {
                $exprs[] = $b;
            }
        }

        return $exprs;
    }

    private static function isThis(?Node $expr): bool
    {
        return $expr instanceof Expr\Variable && $expr->name === 'this';
    }

    /** The name of a property of `$this` */
    private static function getPropertyName(?Node $expr): ?string
    {
        if (!($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\NullsafePropertyFetch)
            || !self::isThis($expr->var)
        ) {
            return null;
        }

        return match (true) {
            $expr->name instanceof Identifier => $expr->name->name,
            $expr->name instanceof Node\Scalar\String_ => $expr->name->value,
            default => null,
        };
    }

    /**
     * @param Set $set
     * @return bool whether the code after the expression is reached
     */
    private function expr(?Node $expr, array &$set): bool
    {
        if ($expr === null || $this->gives_up) {
            return true;
        }

        if (++$this->nodes > self::MAX_NODES || $expr instanceof Expr\Include_ || $expr instanceof Expr\Eval_) {
            $this->gives_up = true;

            return true;
        }

        $name = self::getPropertyName($expr);

        if ($name !== null) {
            $declaring_class = $this->class_storage->declaring_property_ids[$name] ?? null;

            // only a complete pass reports these reads
            if ($declaring_class !== null && $this->self === $this->class_storage->name) {
                $this->gives_up = (!isset($set[$name]) && $this->in_constructor)
                    || $this->codebase->classlike_storage_provider->get($declaring_class)->properties[$name]->type === null;
            }

            return true;
        }

        if ($expr instanceof Node\FunctionLike || $expr instanceof ClassLike || $expr instanceof Expr\Variable) {
            return true;
        }

        if ($expr instanceof Expr\Assign || $expr instanceof Expr\AssignRef) {
            if (!$this->expr($expr->expr, $set)) {
                return false;
            }

            // `$that = $this` may be used to set the properties
            $this->gives_up = $this->gives_up || self::isThis($expr->expr);

            return $this->assign($expr->var, $set);
        }

        if ($expr instanceof Expr\AssignOp\Coalesce) {
            $value_set = $set;
            $this->expr($expr->expr, $value_set);

            return $this->assign($expr->var, $set);
        }

        if ($expr instanceof Expr\Isset_ || $expr instanceof Expr\Empty_) {
            return true;
        }

        if ($expr instanceof Expr\Exit_ || $expr instanceof Expr\Throw_) {
            $this->children($expr, $set);

            return false;
        }

        if ($expr instanceof Expr\Ternary) {
            if (!$this->expr($expr->cond, $set)) {
                return false;
            }

            $ends = [];

            foreach ([[$expr->if, true], [$expr->else, false]] as [$branch, $truth]) {
                $end = $set + self::proves($expr->cond, $truth);
                $ends[] = $this->expr($branch, $end) ? $end : null;
            }

            return $this->join(self::meet(...$ends), $set);
        }

        if ($expr instanceof Expr\Match_) {
            if (!$this->expr($expr->cond, $set)) {
                return false;
            }

            $end = null;

            foreach ($expr->arms as $arm) {
                $arm_set = $set;
                $end = $this->expr($arm->body, $arm_set) ? self::meet($end, $arm_set) : $end;
            }

            return $this->join($end, $set);
        }

        if ($expr instanceof Expr\BinaryOp\BooleanAnd
            || $expr instanceof Expr\BinaryOp\BooleanOr
            || $expr instanceof Expr\BinaryOp\Coalesce
        ) {
            if (!$expr instanceof Expr\BinaryOp\Coalesce && !$this->expr($expr->left, $set)) {
                return false;
            }

            $right_set = $set + ($expr instanceof Expr\BinaryOp\Coalesce
                ? []
                : self::proves($expr->left, $expr instanceof Expr\BinaryOp\BooleanAnd));
            $this->expr($expr->right, $right_set);

            return true;
        }

        if ($expr instanceof Expr\CallLike) {
            return $this->call($expr, $set);
        }

        if ($expr instanceof Expr\Array_ && count($expr->items) === 2 && self::isThis($expr->items[0]?->value)) {
            $method = $expr->items[1]?->value;

            // `[$this, 'method']` is taken as a call
            return !$method instanceof Node\Scalar\String_
                || $this->follow(
                    new MethodIdentifier($this->class_storage->name, strtolower($method->value)),
                    $set,
                    false,
                );
        }

        return $this->children($expr, $set);
    }

    /**
     * @param Set|null $end
     * @param Set $set
     * @param-out Set $set
     */
    private function join(?array $end, array &$set): bool
    {
        $set = $end ?? $set;

        return $end !== null;
    }

    /** @param Set $set */
    private function children(Node $node, array &$set): bool
    {
        foreach ($node->getSubNodeNames() as $sub_node_name) {
            /** @psalm-suppress MixedAssignment */
            $sub_nodes = $node->$sub_node_name;

            foreach (is_array($sub_nodes) ? $sub_nodes : [$sub_nodes] as $sub_node) {
                if ($sub_node instanceof Node
                    && !$sub_node instanceof Name
                    && !$sub_node instanceof Identifier
                    && !$this->expr($sub_node, $set)
                ) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param Set $set */
    private function assign(Node $target, array &$set): bool
    {
        $name = self::getPropertyName($target);

        if ($name !== null) {
            $declaring_class = $this->class_storage->declaring_property_ids[$name] ?? null;

            // the class and the code each have their own if it is private
            if ($declaring_class !== null
                && ($this->codebase->classlike_storage_provider->get($declaring_class)->properties[$name]->visibility
                        !== ClassLikeAnalyzer::VISIBILITY_PRIVATE
                    || ($this->codebase->classlike_storage_provider->get($this->self)->declaring_property_ids[$name]
                        ?? null) === $declaring_class)
            ) {
                $set[$name] = true;
            }

            return true;
        }

        if ($target instanceof Expr\ArrayDimFetch) {
            return $this->expr($target->dim, $set) && $this->assign($target->var, $set);
        }

        if ($target instanceof Expr\List_ || $target instanceof Expr\Array_) {
            foreach ($target->items as $item) {
                if ($item !== null) {
                    $this->assign($item->value, $set);
                }
            }

            return true;
        }

        return $this->expr($target, $set);
    }

    /** @param Set $set */
    private function call(Expr\CallLike $call, array &$set): bool
    {
        if (($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall) && !self::isThis($call->var)
            && !$this->expr($call->var, $set)
        ) {
            return false;
        }

        $name = $call instanceof Expr\New_ ? null : $call->name;
        $method_id = null;
        $storage = null;

        if ($call instanceof Expr\FuncCall && $name instanceof Name) {
            $storage = $this->getFunctionStorage($name);
        } elseif ($name instanceof Identifier && $call instanceof Expr\StaticCall && $call->class instanceof Name) {
            $method_id = $this->getStaticallyCalledMethod($call->class, strtolower($name->name));
        } elseif ($name instanceof Identifier && !$call instanceof Expr\StaticCall && self::isThis($call->var)) {
            $method_id = $this->codebase->methods->getCalledMethodId(
                $this->class_storage->name,
                strtolower($name->name),
                $this->self,
                false,
            );
        } elseif ($call instanceof Expr\FuncCall && $name instanceof Expr) {
            if (!$this->expr($name, $set)) {
                return false;
            }
        } elseif ($call instanceof Expr\MethodCall && self::isThis($call->var)) {
            $this->gives_up = true;

            return true;
        }

        $declaring_id = $method_id === null ? null : $this->codebase->methods->getDeclaringMethodId($method_id);

        if ($declaring_id !== null && $this->codebase->methods->hasStorage($declaring_id)) {
            $storage = $this->codebase->methods->getStorage($declaring_id);
            $this->called[strtolower((string) $declaring_id)] = true;
        }

        foreach ($call->isFirstClassCallable() ? [] : $call->getArgs() as $i => $arg) {
            $param = $storage->params[$i] ?? null;

            if ($storage !== null && $arg->name !== null) {
                foreach ($storage->params as $named_param) {
                    $param = $named_param->name === $arg->name->name ? $named_param : $param;
                }
            } elseif ($param === null && $storage !== null && $storage->params !== []) {
                $last_param = $storage->params[count($storage->params) - 1];
                $param = $last_param->is_variadic ? $last_param : null;
            }

            if (!($param?->by_ref === true ? $this->assign($arg->value, $set) : $this->expr($arg->value, $set))) {
                return false;
            }
        }

        if ($storage === null) {
            return true;
        }

        foreach ($storage->assertions as $assertion) {
            if (is_string($assertion->var_id) && str_starts_with($assertion->var_id, '$this->')) {
                $this->gives_up = true;
            }
        }

        if (self::neverReturns($storage)) {
            return false;
        }

        return $method_id === null || $this->follow($method_id, $set, $call instanceof Expr\StaticCall);
    }

    private function getFunctionStorage(Name $name): ?FunctionLikeStorage
    {
        $file_path = $this->codebase->classlike_storage_provider->get($this->code_class)->location?->file_path;

        foreach ([(string) ($name->getAttribute('resolvedName') ?? $name), $name->toString()] as $function_id) {
            try {
                return $this->codebase->functions->getStorageForSymbolLookup(strtolower($function_id), $file_path);
            } catch (UnexpectedValueException) {
            }
        }

        return null;
    }

    /** @param lowercase-string $method_name */
    private function getStaticallyCalledMethod(Name $class, string $method_name): ?MethodIdentifier
    {
        $storages = $this->codebase->classlike_storage_provider;
        $class_name = match ($class->toLowerString()) {
            'self' => $this->self,
            'static' => $this->class_storage->name,
            'parent' => $storages->get($this->self)->parent_class,
            default => (string) ($class->getAttribute('resolvedName') ?? $class),
        };

        if ($class_name === null) {
            return null;
        }

        $class_name = $this->codebase->classlikes->getUnAliasedName($class_name);

        return $storages->has($class_name) ? new MethodIdentifier($class_name, $method_name) : null;
    }

    private function isFollowed(MethodIdentifier $declaring_id, MethodIdentifier $appearing_id, bool $is_static): bool
    {
        $storage = $this->codebase->methods->getStorage($declaring_id);

        if ($storage->is_static) {
            return false;
        }

        $is_of_the_class = strtolower($appearing_id->fq_class_name) === strtolower($this->class_storage->name)
            || $this->codebase->classlikes->classExtends($this->class_storage->name, $appearing_id->fq_class_name);

        if (!$is_of_the_class || $is_static || $this->follows_nonprivate) {
            return $is_of_the_class;
        }

        // a child may override the others
        return $storage->final
            || $storage->visibility === ClassLikeAnalyzer::VISIBILITY_PRIVATE
            || $this->codebase->classlike_storage_provider->get($appearing_id->fq_class_name)->final;
    }

    /** @param Set $set */
    private function follow(MethodIdentifier $method_id, array &$set, bool $is_static_call): bool
    {
        $declaring_id = $this->codebase->methods->getDeclaringMethodId($method_id);
        $appearing_id = $this->codebase->methods->getAppearingMethodId($method_id);
        $id = (string) $appearing_id;

        if ($declaring_id === null
            || $appearing_id === null
            || isset($this->running[$id])
            || !$this->codebase->methods->hasStorage($declaring_id)
            || !$this->isFollowed($declaring_id, $appearing_id, $is_static_call)
        ) {
            return true;
        }

        $storage = $this->codebase->classlike_storage_provider->get($declaring_id->fq_class_name);

        if ($declaring_id->method_name === '__construct') {
            if ($storage->stubbed) {
                $this->setPropertiesOfStubs($storage, $set);

                return true;
            }

            foreach ($storage->properties as $name => $property) {
                if ($property->is_promoted) {
                    $set[$name] = true;
                }
            }
        }

        if (!$storage->user_defined || $storage->stubbed) {
            return true;
        }

        $class = strtolower($storage->name) === strtolower($this->class_storage->name)
            ? $this->class
            : ClassLikeNodes::find($this->codebase, $storage->name);

        if ($class === null) {
            $this->gives_up = true;

            return true;
        }

        $stmts = null;

        foreach ($class->getMethods() as $method) {
            if (strtolower($method->name->name) === $declaring_id->method_name) {
                $stmts = $method->stmts;
            }
        }

        if ($stmts === null) {
            return true;
        }

        $caller = [$this->self, $this->code_class, $this->in_constructor, $this->returns, $this->breaks];
        $this->self = $appearing_id->fq_class_name;
        $this->code_class = $storage->name;
        $this->in_constructor = $declaring_id->method_name === '__construct';
        $this->returns = $this->breaks = null;
        $this->running[$id] = true;

        $end = self::meet($this->run($stmts, $set), $this->returns);

        array_pop($this->running);
        [$this->self, $this->code_class, $this->in_constructor, $this->returns, $this->breaks] = $caller;

        return $this->join($end, $set);
    }

    /**
     * A built-in class sets the properties it declares, and those of the ones it extends
     *
     * @param Set $set
     */
    private function setPropertiesOfStubs(ClassLikeStorage $storage, array &$set): void
    {
        if ($storage->location !== null
            && ClassAnalyzer::hasStubbedUserlandConstructor($storage, $this->codebase->config)
        ) {
            $this->gives_up = true;

            return;
        }

        $storages = $this->codebase->classlike_storage_provider;
        $self_storage = $storages->get($this->self);

        foreach ([$storage->name, ...$storage->parent_classes] as $class_name) {
            $stub = $storages->get($class_name);

            if (!$stub->stubbed) {
                break;
            }

            foreach (ClassAnalyzer::getWithUsedTraits($this->codebase, $stub) as $declaring_storage) {
                foreach ($declaring_storage->properties as $name => $_) {
                    if (StaticCallAnalyzer::isPropertyOf($self_storage, $name, $declaring_storage)) {
                        $set[$name] = true;
                    }
                }
            }
        }
    }

    private static function neverReturns(FunctionLikeStorage $storage): bool
    {
        return ($storage->return_type ?? $storage->signature_return_type)?->isNever() === true;
    }
}

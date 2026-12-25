<?php

declare(strict_types=1);

namespace Psalm\Internal\Provider\ReturnTypeProvider;

use Closure;
use Override;
use PhpParser;
use Psalm\CodeLocation;
use Psalm\Context;
use Psalm\Exception\ComplicatedExpressionException;
use Psalm\Internal\Algebra;
use Psalm\Internal\Algebra\FormulaGenerator;
use Psalm\Internal\Analyzer\Statements\Expression\ArrayAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\Call\ArgumentsAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\CallAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\ExpressionIdentifier;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Type\ArrayType;
use Psalm\Internal\Type\AssertionReconciler;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Internal\Type\TypeCombiner;
use Psalm\Issue\InvalidReturnType;
use Psalm\IssueBuffer;
use Psalm\Node\Expr\VirtualVariable;
use Psalm\Node\VirtualArg;
use Psalm\Plugin\EventHandler\Event\FunctionReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\FunctionReturnTypeProviderInterface;
use Psalm\Storage\Assertion;
use Psalm\Storage\Assertion\Truthy;
use Psalm\Type;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TMixed;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\Reconciler;
use Psalm\Type\Union;

use function array_any;
use function array_filter;
use function array_intersect_key;
use function count;
use function is_int;
use function is_string;
use function spl_object_id;
use function str_contains;
use function str_starts_with;
use function strlen;
use function substr;
use function substr_count;

use const ARRAY_FILTER_USE_BOTH;
use const ARRAY_FILTER_USE_KEY;

/**
 * @internal
 */
final class ArrayFilterReturnTypeProvider implements FunctionReturnTypeProviderInterface
{
    /**
     * @return array<lowercase-string>
     * @psalm-pure
     */
    #[Override]
    public static function getFunctionIds(): array
    {
        return ['array_filter'];
    }

    #[Override]
    public static function getFunctionReturnType(FunctionReturnTypeProviderEvent $event): Union
    {
        $statements_source = $event->getStatementsSource();
        $call_args = $event->getCallArgs();
        $context = $event->getContext();
        if (!$statements_source instanceof StatementsAnalyzer
            || !$call_args
        ) {
            return Type::getMixed();
        }

        $array_arg = ArgumentsAnalyzer::getArgByPositionOrName($call_args, 0, 'array');
        $callback_arg = ArgumentsAnalyzer::getArgByPositionOrName($call_args, 1, 'callback');
        $mode_arg = ArgumentsAnalyzer::getArgByPositionOrName($call_args, 2, 'mode');

        $array_arg_type = $array_arg ? $statements_source->node_data->getType($array_arg->value) : null;
        $array_atomic = $array_arg_type
            ? ArrayType::getOnlyArray(ArrayAnalyzer::getUnpackedType($statements_source->codebase, $array_arg_type))
            : null;
        if (!$array_atomic instanceof TArray && !$array_atomic instanceof TKeyedArray) {
            $array_atomic = Type::getArrayAtomic();
        }

        $array = ArrayType::infer($array_atomic);
        $inner_type = $array->value;
        $key_type = $array->key;

        // an unpacked argument may give a callback or a mode
        if (array_any($call_args, static fn(PhpParser\Node\Arg $arg): bool => $arg->unpack)) {
            return self::getArrayType($key_type, $inner_type);
        }

        // the callback is not called without elements
        if ($array_arg_type?->isEmptyArray()) {
            return $array_arg_type;
        }

        if (!$callback_arg || $statements_source->node_data->getType($callback_arg->value)?->isNull()) {
            return self::filterItems(
                $statements_source,
                $array_atomic,
                static fn(Union $type): Union => self::getTruthyType($statements_source, $context, $type),
                static fn(Union $type): bool => $type->isAlwaysTruthy(),
            );
        }

        $mode_type = $mode_arg ? $statements_source->node_data->getType($mode_arg->value) : Type::getInt(false, 0);
        $mode = $mode_type && $mode_type->isSingleIntLiteral() ? $mode_type->getSingleIntLiteral()->value : null;

        if ($mode === ARRAY_FILTER_USE_KEY) {
            $key_type = self::narrowKeyByPredicate($statements_source, $context, $callback_arg, $key_type, 0);

            // the values of the keys of a shape the callback rejects are not in the result
            if ($array_atomic instanceof TKeyedArray && $array_atomic->fallback_params === null) {
                $kept_value_types = [];

                foreach ($array_atomic->properties as $key => $property_type) {
                    $key_atomic = match (true) {
                        is_int($key) => new TLiteralInt($key),
                        isset($array_atomic->class_strings[$key]) => new TLiteralClassString($key),
                        default => Type::getAtomicStringFromLiteral($key),
                    };

                    if (UnionTypeComparator::isContainedBy(
                        $statements_source->getCodebase(),
                        new Union([$key_atomic]),
                        $key_type,
                    )) {
                        $kept_value_types[] = $property_type->setPossiblyUndefined(false);
                    }
                }

                $inner_type = $kept_value_types !== []
                    ? Type::combineUnionTypeArray($kept_value_types, $statements_source->getCodebase())
                    : Type::getNever();
            }
        } elseif ($mode === ARRAY_FILTER_USE_BOTH) {
            $inner_type = self::narrowByPredicate(
                $statements_source,
                $context,
                $callback_arg,
                $inner_type,
                0,
                false,
            );
            $key_type = self::narrowKeyByPredicate($statements_source, $context, $callback_arg, $key_type, 1);
        } elseif ($mode !== null) {
            // PHP takes any other mode for 0
            if (self::isVoidClosure($statements_source, $callback_arg->value)) {
                IssueBuffer::maybeAdd(
                    new InvalidReturnType(
                        'No return type could be found in the closure passed to array_filter',
                        $event->getCodeLocation(),
                    ),
                    $statements_source->getSuppressedIssues(),
                );

                return Type::getArray();
            }

            [$predicate_assertions, $location] = self::getAssertionsOfPredicate(
                $statements_source,
                $context,
                $callback_arg,
                $inner_type,
                0,
                true,
                $array_arg,
            );
            $inner_type = self::narrowByAssertions(
                $statements_source,
                $predicate_assertions,
                '$filtered',
                $inner_type,
                $array_arg ? $location : null,
            );

            // each key keeps its own type
            if ($array_atomic instanceof TKeyedArray && !$array_atomic->is_list && !$inner_type->isNever()) {
                return self::filterItems(
                    $statements_source,
                    $array_atomic,
                    static fn(Union $type): Union => self::getAcceptedType(
                        $statements_source,
                        $predicate_assertions,
                        $type,
                    ),
                    static fn(Union $type): bool => self::rejectsOnlyNull($callback_arg->value)
                        && !array_any(
                            $type->getAtomicTypes(),
                            static fn(Atomic $atomic): bool => $atomic instanceof TNull
                                || $atomic instanceof TMixed
                                || $atomic instanceof TTemplateParam
                                || $atomic instanceof TTypeVariable,
                        ),
                );
            }
        }

        return self::getArrayType($key_type, $inner_type);
    }

    /**
     * @psalm-pure
     */
    private static function getArrayType(Union $key_type, Union $value_type): Union
    {
        return $key_type->isNever() || $value_type->isNever()
            ? Type::getEmptyArray()
            : new Union([new TArray([$key_type, $value_type])]);
    }

    /**
     * @psalm-capabilities read-props
     */
    private static function isVoidClosure(StatementsAnalyzer $statements_source, PhpParser\Node\Expr $callback): bool
    {
        return ($callback instanceof PhpParser\Node\Expr\Closure
                || $callback instanceof PhpParser\Node\Expr\ArrowFunction)
            && array_any(
                $statements_source->node_data->getType($callback)?->getClosureTypes() ?? [],
                static fn(TClosure $closure): bool => $closure->return_type?->isVoid() ?? false,
            );
    }

    /**
     * The part of the type of a value the callback can accept, never when it accepts none
     *
     * @param list<array<string, array<array<int, Assertion>>>|null> $predicate_assertions
     */
    private static function getAcceptedType(
        StatementsAnalyzer $statements_source,
        array $predicate_assertions,
        Union $type,
    ): Union {
        $is_possibly_undefined = $type->possibly_undefined;
        $type = $type->setPossiblyUndefined(false);
        $accepted_type = self::narrowByAssertions($statements_source, $predicate_assertions, '$filtered', $type, null);

        // a predicate that can't hold gives the type it asserts
        return UnionTypeComparator::canExpressionTypesBeIdentical(
            $statements_source->getCodebase(),
            $accepted_type,
            $type,
        ) ? $accepted_type->setPossiblyUndefined($is_possibly_undefined) : Type::getNever();
    }

    /**
     * Whether the callback is `fn($v) => $v !== null` or `fn($v) => !is_null($v)`: it keeps any other value
     *
     * @psalm-mutation-free
     */
    private static function rejectsOnlyNull(PhpParser\Node\Expr $callback): bool
    {
        if (!$callback instanceof PhpParser\Node\Expr\Closure
            && !$callback instanceof PhpParser\Node\Expr\ArrowFunction
        ) {
            return false;
        }

        $param = $callback->params[0]->var ?? null;
        $stmts = $callback->getStmts();
        $condition = count($stmts) === 1 && $stmts[0] instanceof PhpParser\Node\Stmt\Return_ ? $stmts[0]->expr : null;

        $tested = match (true) {
            $condition instanceof PhpParser\Node\Expr\BinaryOp\NotIdentical => match (true) {
                self::isNull($condition->right) => $condition->left,
                self::isNull($condition->left) => $condition->right,
                default => null,
            },
            $condition instanceof PhpParser\Node\Expr\BooleanNot
                && $condition->expr instanceof PhpParser\Node\Expr\FuncCall
                && $condition->expr->name instanceof PhpParser\Node\Name
                && $condition->expr->name->toLowerString() === 'is_null'
                && !$condition->expr->isFirstClassCallable() => $condition->expr->getArgs()[0]->value ?? null,
            default => null,
        };

        return $param instanceof PhpParser\Node\Expr\Variable
            && $tested instanceof PhpParser\Node\Expr\Variable
            && is_string($param->name)
            && $param->name === $tested->name;
    }

    /**
     * @psalm-mutation-free
     */
    private static function isNull(PhpParser\Node\Expr $expr): bool
    {
        return $expr instanceof PhpParser\Node\Expr\ConstFetch && $expr->name->toLowerString() === 'null';
    }

    /**
     * What array_filter() keeps of each item
     *
     * @param Closure[_](Union): Union $narrow the type of the accepted values of a type, never if there are none
     * @param Closure[_](Union): bool $accepts_all whether each value of a type is accepted
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    private static function filterItems(
        StatementsAnalyzer $statements_source,
        TArray|TKeyedArray $array,
        Closure $narrow,
        Closure $accepts_all,
    ): Union {
        $filtered_arrays = [];

        // each shape keeps its own keys
        foreach ($array instanceof TKeyedArray ? $array->getDisjointMembers() : [$array] as $shape) {
            $properties = [];
            $is_list = false;

            // the known elements of a list of any length are of the type of the others
            if ($shape instanceof TKeyedArray && ($shape->fallback_params === null || !$shape->is_list)) {
                $fallback_params = $shape->fallback_params;
                $is_list = $shape->is_list && count($shape->properties) === 1;

                foreach ($shape->properties as $key => $property_type) {
                    $accepted_type = $narrow($property_type);

                    if (!$accepted_type->isNever()) {
                        $properties[$key] = $accepted_type->setPossiblyUndefined(
                            $property_type->possibly_undefined || !$accepts_all($property_type),
                        );
                    }
                }
            } else {
                $generic_array = ArrayType::infer($shape);
                $fallback_params = [$generic_array->key, $generic_array->value];
            }

            if ($fallback_params !== null) {
                $fallback_params[1] = $narrow($fallback_params[1]);

                if ($fallback_params[0]->isNever() || $fallback_params[1]->isNever()) {
                    $fallback_params = null;
                }
            }

            $filtered_arrays[] = match (true) {
                $properties !== [] => TKeyedArray::make(
                    $properties,
                    $shape instanceof TKeyedArray && $shape->class_strings !== null
                        ? array_intersect_key($shape->class_strings, $properties) ?: null
                        : null,
                    $fallback_params,
                    $is_list,
                ),
                $fallback_params !== null => new TArray($fallback_params),
                default => Type::getEmptyArrayAtomic(),
            };
        }

        return TypeCombiner::combine($filtered_arrays, $statements_source->getCodebase());
    }

    private static function getTruthyType(StatementsAnalyzer $statements_source, Context $context, Union $type): Union
    {
        return AssertionReconciler::reconcile(
            new Truthy(),
            $type,
            '',
            $statements_source,
            $context->inside_loop,
            [],
            null,
            $statements_source->getSuppressedIssues(),
        );
    }

    /**
     * The functions a callback names (`'is_int'`, `is_int(...)`, a variable holding such names), none when they can't
     * be known
     *
     * @return list<string>
     */
    private static function getPredicateFunctionIds(
        StatementsAnalyzer $statements_source,
        PhpParser\Node\Arg $function_call_arg,
    ): array {
        $callback = $function_call_arg->value;

        if ($callback instanceof PhpParser\Node\Expr\CallLike && $callback->isFirstClassCallable()) {
            return CallAnalyzer::getFunctionIdsFromFirstClassCallable($statements_source, $callback);
        }

        $callback_type = $statements_source->node_data->getType($callback);

        return $callback_type
            ? CallAnalyzer::getFunctionIdsFromCallable($statements_source, $callback, $callback_type)
            : [];
    }

    /**
     * What each function the callback may be asserts on its argument, null for one that asserts nothing
     *
     * @param list<string> $mapping_function_ids
     * @param list<array<string, array<array<int, Assertion>>>> $assertions
     * @return list<array<string, array<array<int, Assertion>>>|null>
     * @psalm-capabilities read-props
     */
    private static function getPredicateAssertions(
        StatementsAnalyzer $statements_source,
        PhpParser\Node\Arg $function_call_arg,
        array $mapping_function_ids,
        array $assertions,
        string $assertion_id,
    ): array {
        $predicate_assertions = [];

        foreach ($assertions as $function_assertions) {
            $predicate_assertions[] = isset($function_assertions[$assertion_id])
                ? ['' => $function_assertions[$assertion_id]]
                : null;
        }

        $receiver = null;

        if ($function_call_arg->value instanceof PhpParser\Node\Expr\MethodCall) {
            $receiver = $function_call_arg->value->var;
        } elseif ($function_call_arg->value instanceof PhpParser\Node\Expr\Array_) {
            $receiver = $function_call_arg->value->items[0]->value ?? null;
        }

        $receiver_type = $receiver ? $statements_source->node_data->getType($receiver) : null;

        $receiver_types = $receiver_type
            ? array_filter($receiver_type->getAtomicTypes(), static fn(Atomic $type): bool => !$type instanceof TNull)
            : [];

        // the method of a template or of an `object` has no id, so what it asserts is not known
        if (count($mapping_function_ids) < count($receiver_types)) {
            $predicate_assertions[] = null;
        }

        return $predicate_assertions;
    }

    /**
     * The type of the values at least one of the predicates can accept
     *
     * @param list<array<string, array<array<int, Assertion>>>|null> $predicate_assertions
     * @param CodeLocation|null $location where to report predicates that accept no value, or a single one that
     *                                    accepts them all
     */
    private static function narrowByAssertions(
        StatementsAnalyzer $statements_source,
        array $predicate_assertions,
        string $var_id,
        Union $type,
        ?CodeLocation $location,
    ): Union {
        $codebase = $statements_source->getCodebase();
        $narrowed_type = null;
        $last_assertions = [];

        foreach ($predicate_assertions as $assertions) {
            if ($assertions === null) {
                return $type;
            }

            $last_assertions = $assertions;
        }

        if (count($predicate_assertions) > 1) {
            foreach ($predicate_assertions as $assertions) {
                $predicate_type = self::reconcile($statements_source, $assertions ?? [], $var_id, $type, null);

                // a predicate that can't hold gives the type it asserts, which is none of the values
                if (!$predicate_type->isNever()
                    && UnionTypeComparator::canExpressionTypesBeIdentical(
                        $codebase,
                        $predicate_type,
                        ArrayAnalyzer::addHiddenIntKey($type),
                    )
                ) {
                    $narrowed_type = Type::combineUnionTypes($narrowed_type, $predicate_type, $codebase);
                }
            }
        }

        return $narrowed_type ?? self::reconcile($statements_source, $last_assertions, $var_id, $type, $location);
    }

    /**
     * @param array<string, array<array<int, Assertion>>> $assertions
     */
    private static function reconcile(
        StatementsAnalyzer $statements_source,
        array $assertions,
        string $var_id,
        Union $type,
        ?CodeLocation $location,
    ): Union {
        $changed_var_ids = [];
        $keyed_assertions = [];

        foreach ($assertions as $path => $path_assertions) {
            $keyed_assertions[$var_id . $path] = $path_assertions;
        }

        if ($keyed_assertions === []) {
            return $type;
        }

        [$reconciled_types, $_] = Reconciler::reconcileKeyedTypes(
            $keyed_assertions,
            // the conditions on the offsets are checked in the callback
            array_intersect_key($keyed_assertions, [$var_id => true]),
            [$var_id => $type],
            [],
            $changed_var_ids,
            [$var_id => true],
            $statements_source,
            $statements_source->getTemplateTypeMap() ?: [],
            false,
            $location,
        );

        return $reconciled_types[$var_id] ?? $type;
    }

    /**
     * The type of the keys narrowed to those for which the callback can return true. A string key type also stands for
     * the ints it may hide: it is kept when the callback accepts them.
     */
    private static function narrowKeyByPredicate(
        StatementsAnalyzer $statements_source,
        Context $context,
        PhpParser\Node\Arg $function_call_arg,
        Union $key_type,
        int $param_offset,
    ): Union {
        $read_key_type = ArrayAnalyzer::getReadKeyType($key_type);
        $narrowed_type = self::narrowByPredicate(
            $statements_source,
            $context,
            $function_call_arg,
            $read_key_type,
            $param_offset,
            // a named function is only known by what it asserts on its first argument
            $param_offset === 0,
        );

        return $read_key_type->from_array_key && $narrowed_type->hasInt() ? $key_type : $narrowed_type;
    }

    /**
     * The type narrowed to the values for which the callback, given them at the parameter offset, can return true
     *
     * @param PhpParser\Node\Arg|null $array_arg the array the callback is called on, to also report the issues of that
     *                                           call and the conditions that always or never hold
     */
    public static function narrowByPredicate(
        StatementsAnalyzer $statements_source,
        Context $context,
        PhpParser\Node\Arg $function_call_arg,
        Union $type,
        int $param_offset,
        bool $allow_function_ids,
        ?PhpParser\Node\Arg $array_arg = null,
    ): Union {
        [$predicate_assertions, $location] = self::getAssertionsOfPredicate(
            $statements_source,
            $context,
            $function_call_arg,
            $type,
            $param_offset,
            $allow_function_ids,
            $array_arg,
        );

        return self::narrowByAssertions(
            $statements_source,
            $predicate_assertions,
            '$filtered',
            $type,
            $array_arg ? $location : null,
        );
    }

    /**
     * What each function the callback may be asserts on the value it is given (the key '') and on its offsets (the
     * key `['a']`), null for one that asserts nothing, and where to report it
     *
     * @return array{list<array<string, array<array<int, Assertion>>>|null>, CodeLocation}
     */
    private static function getAssertionsOfPredicate(
        StatementsAnalyzer $statements_source,
        Context $context,
        PhpParser\Node\Arg $function_call_arg,
        Union $type,
        int $param_offset,
        bool $allow_function_ids,
        ?PhpParser\Node\Arg $array_arg,
    ): array {
        $predicate_assertions = [null];
        $location = new CodeLocation($statements_source, $function_call_arg->value);

        $mapping_function_ids = $allow_function_ids
            ? self::getPredicateFunctionIds($statements_source, $function_call_arg)
            : [];

        if ($mapping_function_ids !== []) {
            // Derived from the call's position (see ArrayMapReturnTypeProvider), as the ids of taint graph nodes are
            // built from it
            $fake_var_discriminator = $function_call_arg->getStartFilePos();
            $called_array_arg = $array_arg;
            $array_var_id = $array_arg
                ? ExpressionIdentifier::getExtendedVarId($array_arg->value, null, $statements_source)
                : null;

            // the values, or an array that is not a variable (a call), are stood in for by a variable holding them,
            // whose offsets the callback is asserted on
            if ($called_array_arg === null || $array_var_id === null) {
                $fake_array_var_name = "__fake_{$fake_var_discriminator}_array_var__";
                $array_var_id = '$' . $fake_array_var_name;
                $context->vars_in_scope[$array_var_id] = $array_arg
                    ? $statements_source->node_data->getType($array_arg->value) ?? Type::getArray()
                    : new Union([new TArray([Type::getArrayKey(), $type])]);

                $replaced_arg = $array_arg ?? $function_call_arg;
                $called_array_arg = new VirtualArg(
                    new VirtualVariable($fake_array_var_name, $replaced_arg->value->getAttributes()),
                    false,
                    false,
                    $replaced_arg->getAttributes(),
                );
            }

            $mapping_assertions = [];
            $edits_before = $array_arg ? null : IssueBuffer::startDiscardedRecording();
            ArrayMapReturnTypeProvider::getReturnTypeFromMappingIds(
                $statements_source,
                $mapping_function_ids,
                $context,
                $function_call_arg,
                [$called_array_arg],
                $mapping_assertions,
            );

            if ($edits_before !== null) {
                IssueBuffer::stopDiscardedRecording($edits_before);
            }

            $predicate_assertions = self::getPredicateAssertions(
                $statements_source,
                $function_call_arg,
                $mapping_function_ids,
                $mapping_assertions ?? [],
                $array_var_id . "[\$__fake_{$fake_var_discriminator}_offset_var__]",
            );

            ArrayMapReturnTypeProvider::cleanContext($context, $fake_var_discriminator);
        } elseif ($function_call_arg->value instanceof PhpParser\Node\Expr\Closure
            || $function_call_arg->value instanceof PhpParser\Node\Expr\ArrowFunction
        ) {
            $function_call_stmts = $function_call_arg->value->getStmts();
            $param = $function_call_arg->value->params[$param_offset] ?? null;
            $stmt = $function_call_stmts[0] ?? null;

            if (count($function_call_stmts) === 1
                && $param !== null
                && !$param->variadic
                && $param->var instanceof PhpParser\Node\Expr\Variable
                && is_string($param->var->name)
                && $stmt instanceof PhpParser\Node\Stmt\Return_
                && $stmt->expr
                // the variable no longer holds what the callback was given once written
                && !isset(FormulaGenerator::getAssignedVarIds(
                    $stmt->expr,
                    $context->self,
                    $statements_source->node_data,
                )['$' . $param->var->name])
            ) {
                $cond_object_id = spl_object_id($stmt->expr);

                try {
                    $filter_clauses = FormulaGenerator::getFormula(
                        $cond_object_id,
                        $cond_object_id,
                        $stmt->expr,
                        $context->self,
                        $statements_source,
                        $statements_source->getCodebase(),
                    );
                } catch (ComplicatedExpressionException) {
                    $filter_clauses = [];
                }

                $assertions = [];

                foreach (Algebra::getTruthsFromFormula($filter_clauses, $cond_object_id) as $var_id => $truths) {
                    $path = str_starts_with($var_id, '$' . $param->var->name)
                        ? substr($var_id, strlen($param->var->name) + 1)
                        : null;

                    // a property says nothing of the type of its object, an offset of a mixed value only that it is
                    // an array or an ArrayAccess
                    if ($path === ''
                        || ($path !== null
                            && $path[0] === '['
                            && !$type->hasMixed()
                            && substr_count($path, '[') === 1
                            && !str_contains($path, '->'))
                    ) {
                        $assertions[$path] = $truths;
                    }
                }

                $predicate_assertions = [$assertions ?: null];
                $location = new CodeLocation($statements_source, $stmt);
            }
        }

        return [$predicate_assertions, $location];
    }
}

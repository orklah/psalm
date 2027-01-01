<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Initialization;

use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClassAnalyzer;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\Call\StaticCallAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeStorage;
use Psalm\Storage\MethodStorage;
use UnexpectedValueException;

use function array_intersect_key;
use function array_key_exists;
use function count;
use function explode;
use function implode;
use function is_int;
use function ksort;
use function serialize;
use function str_starts_with;
use function strtolower;
use function substr;

/**
 * Follows a constructor, and the methods it calls on `$this`, to know which properties of the class are set when it
 * ends, as the pass that collects initialisations does (ClassAnalyzer::checkPropertyInitialization()), but without
 * the types
 *
 * @internal
 * @psalm-type State = array{props: array<string, self::NO|self::YES|self::UNSURE>, visited: array<string, bool>}
 */
final class ConstructorInterpreter
{
    public const NO = 0;
    public const YES = 1;
    public const UNSURE = 2;

    private const MAX_OPERATIONS = 200_000;
    private const MAX_DEPTH = 100;

    /** @var array<lowercase-string, array<lowercase-string, array{string, list<array<int, mixed>>}|null>> */
    private static array $compiled = [];

    /** @var array<string, bool> whether each dynamic write may be of a property whose name the types tell */
    private static array $dynamic_writes_by_name = [];

    /** @var array<string, array<string, true>> what complete passes read before it was set, by method */
    public static array $covered = [];

    /** @var array<string, true> the methods the passes can't tell anything about */
    public static array $distrusted = [];

    /** Why the interpretation can't tell what the constructor does */
    public ?string $doubt = null;

    /** @var array<string, array<string, true>> the reads of properties that are not set, by method */
    public array $reads = [];

    /** @var array<lowercase-string, true> the methods called, followed or not */
    public array $called = [];

    /** @var array<string, MethodIdentifier> the same methods, in the classes they are called on */
    public array $called_on = [];

    /** @var array<string, bool> the methods followed, and whether they are those of the class itself */
    public array $followed = [];

    /** Whether the code of the class reads a property without a type, which only a complete pass may report */
    public bool $reads_untyped = false;

    /**
     * Whether the code of the class reads a property after another method wrote it: the complete pass knows the type of
     * what was written, the regular analysis only the declared one
     */
    public bool $reads_written_elsewhere = false;

    /**
     * Whether the code of an ancestor names a member it doesn't have itself, or has with another type: only a complete
     * pass records what it uses then
     */
    public bool $uses_members_of_the_class = false;

    /** @var array<string, string> the method that last wrote each property */
    private array $writers = [];

    /** @var array<string, true> the properties something was written to */
    private array $written = [];

    /** @var list<string> what the class decided while the methods ran */
    private array $decisions = [];

    /** @var array<string, string|null> the key of the run of each constructor of an ancestor, null if several ran */
    private array $runs = [];

    /** @var array<string, array<string, bool>|null> the same, with what a complete pass found set after it */
    private static array $recorded_runs = [];

    /** @var array<string, array<string, bool>> what complete passes found set after the constructor of an ancestor */
    private static array $learned = [];

    private int $operations = 0;
    private bool $wrote_dynamically = false;

    /** @var array<string, string> what describeRedeclaredProperties() says for each method followed in an ancestor */
    private array $redeclared = [];

    /** @var array<string, string> */
    private array $redeclared_by_class = [];

    /** @var array<string, bool> */
    private array $takes_assignment = [];

    /** @var array<string, array{string, list<array<int, mixed>>}|null> what no other class can run */
    private array $own_compiled = [];

    /**
     * @param array<string, self::NO|self::YES|self::UNSURE> $properties whether each property is set when the
     *                                                                    constructor starts
     * @param array<string, bool> $nullable whether the type of each property has null
     */
    public function __construct(
        private readonly Codebase $codebase,
        private readonly ClassLikeStorage $class_storage,
        private readonly ?ClassLike $class,
        private readonly array $properties,
        private readonly array $nullable,
        private readonly bool $follows_nonprivate,
    ) {
    }

    /** @psalm-capabilities write-globals */
    public static function clearCache(): void
    {
        self::$compiled = [];
        self::$dynamic_writes_by_name = [];
        self::$covered = [];
        self::$distrusted = [];
        self::$recorded_runs = [];
        self::$learned = [];
    }

    public static function recordDynamicWrite(
        StatementsAnalyzer $statements_analyzer,
        PropertyFetch $property_fetch,
        bool $by_name,
    ): void {
        $id = strtolower((string) $statements_analyzer->getFQCLN()) . ':' . $property_fetch->getStartFilePos();
        self::$dynamic_writes_by_name[$id] = $by_name || (self::$dynamic_writes_by_name[$id] ?? false);
    }

    public static function startPass(): void
    {
        self::$recorded_runs = [];
    }

    /** What the complete pass knows of the properties after it followed the constructor of an ancestor */
    public static function recordRun(MethodIdentifier $method_id, Context $context): void
    {
        $id = (string) $method_id;

        if (array_key_exists($id, self::$recorded_runs)) {
            self::$recorded_runs[$id] = null;

            return;
        }

        $are_set = [];

        foreach ($context->vars_in_scope as $var_id => $type) {
            if (str_starts_with($var_id, '$this->')) {
                $are_set[substr($var_id, 7)] = $type->initialized;
            }
        }

        self::$recorded_runs[$id] = $are_set;
    }

    /**
     * What the constructor of the class leaves the properties at: at each of its `return` together, and at its end.
     * Null where it isn't reached.
     *
     * @return array{
     *     ?array<string, self::NO|self::YES|self::UNSURE>,
     *     ?array<string, self::NO|self::YES|self::UNSURE>,
     * }
     */
    public function interpret(): array
    {
        $state = ['props' => $this->properties, 'visited' => []];
        $name = $this->class_storage->name;
        $declaring = $this->class_storage->declaring_method_ids['__construct'] ?? null;
        $appearing = $this->class_storage->appearing_method_ids['__construct'] ?? null;

        if ($declaring === null || $appearing === null) {
            $this->doubt = 'no constructor';

            return [null, null];
        }

        if (strtolower($appearing->fq_class_name) !== strtolower($name)) {
            // the class only runs the constructor it inherits
            $frame = new Frame($name, $name, false, '__construct', '');
            $state = $this->callStatic($appearing->fq_class_name, '__construct', [], $frame, $state);

            return [null, $state === null ? null : $state['props']];
        }

        $body = $this->getBody($declaring);

        if ($body === null) {
            $this->doubt ??= 'no body';

            return [null, null];
        }

        $frame = new Frame(
            $name,
            $declaring->fq_class_name,
            strtolower($declaring->fq_class_name) !== strtolower($name),
            $body[0],
            strtolower((string) $declaring),
        );
        $this->followed[$frame->id] = true;
        $end = $this->run($body[1], $state, $frame);

        return [$frame->returns === null ? null : $frame->returns['props'], $end === null ? null : $end['props']];
    }

    /** @return array{string, list<array<int, mixed>>}|null the name of the method as written, and what it does */
    private function getBody(MethodIdentifier $method_id): ?array
    {
        $class_name = $this->codebase->classlikes->getUnAliasedName($method_id->fq_class_name);
        $class_name_lc = strtolower($class_name);

        $is_own = $class_name_lc === strtolower($this->class_storage->name);

        if (isset(self::$compiled[$class_name_lc])
            && array_key_exists($method_id->method_name, self::$compiled[$class_name_lc])
        ) {
            return self::$compiled[$class_name_lc][$method_id->method_name];
        }

        if ($is_own && array_key_exists($method_id->method_name, $this->own_compiled)) {
            return $this->own_compiled[$method_id->method_name];
        }

        $class = $is_own ? $this->class : ClassLikeNodes::find($this->codebase, $class_name);

        if ($class === null) {
            $this->doubt ??= 'no code of ' . $class_name;

            return null;
        }

        $compiled = null;

        foreach ($class->getMethods() as $method) {
            if (strtolower($method->name->name) === $method_id->method_name) {
                $compiled = self::compile($method);

                break;
            }
        }

        if ($is_own && $this->class_storage->dependent_classlikes === []) {
            return $this->own_compiled[$method_id->method_name] = $compiled;
        }

        return self::$compiled[$class_name_lc][$method_id->method_name] = $compiled;
    }

    /** @return array{string, list<array<int, mixed>>}|null */
    private static function compile(ClassMethod $method): ?array
    {
        return $method->stmts === null
            ? null
            : [$method->name->name, BodyCompiler::compile($method->stmts)];
    }

    /**
     * @param list<array<int, mixed>> $ops
     * @param State $state
     * @return State|null null if the end of the operations isn't reached
     */
    private function run(array $ops, array $state, Frame $frame): ?array
    {
        foreach ($ops as $op) {
            if ($this->doubt !== null) {
                return $state;
            }

            if (++$this->operations > self::MAX_OPERATIONS) {
                $this->doubt = 'too long';

                return $state;
            }

            if (isset(BodyCompiler::OF_A_PROPERTY[$op[0]])) {
                $this->uses_members_of_the_class = $this->uses_members_of_the_class
                    || (isset($this->class_storage->declaring_property_ids[$op[1]])
                        && !isset($this->codebase->classlike_storage_provider->get($frame->self)
                            ->declaring_property_ids[$op[1]]));
            }

            switch ($op[0]) {
                case BodyCompiler::CALLABLE:
                    $this->checkMethod(strtolower((string) $op[1]), $frame);

                    break;

                case BodyCompiler::ASSIGN:
                    $this->writers[$op[1]] = $frame->id;

                    if (isset($state['props'][$op[1]]) && $state['props'][$op[1]] !== self::YES) {
                        $state['props'][$op[1]] = $this->assign($op, $state, $frame);
                        $this->written[$op[1]] = true;
                    }

                    break;

                case BodyCompiler::READ:
                    if ($frame->self === $this->class_storage->name) {
                        $this->checkRead($op[1], $frame);
                    }

                    if (isset($state['props'][$op[1]]) && $state['props'][$op[1]] !== self::YES) {
                        $this->read($op[1] . $op[2], $state['props'][$op[1]], $frame);
                        $state['props'][$op[1]] = self::UNSURE;
                    }

                    break;

                case BodyCompiler::SET:
                    if (isset($state['props'][$op[1]])) {
                        $state['props'][$op[1]] = self::YES;
                    }

                    break;

                case BodyCompiler::MAY_SET:
                    if ($op[2]) {
                        $this->writers[$op[1]] = $frame->id;
                    }

                    if (isset($state['props'][$op[1]]) && $state['props'][$op[1]] === self::NO) {
                        $state['props'][$op[1]] = self::UNSURE;
                        $this->written[$op[1]] = true;
                    }

                    break;

                case BodyCompiler::READ_UNDER_ISSET:
                    if ($frame->self === $this->class_storage->name) {
                        $this->checkRead($op[1], $frame);
                    }

                    break;

                case BodyCompiler::NOT_SET:
                    // where isset() is false, a property that can't be null has no value
                    if (($state['props'][$op[1]] ?? null) === self::NO
                        && $frame->is_constructor
                        && !($this->nullable[$op[1]] ?? false)
                    ) {
                        $state['props'][$op[1]] = self::YES;
                    }

                    break;

                case BodyCompiler::UNSET:
                    if (($this->properties[$op[1]] ?? self::YES) !== self::YES) {
                        $state['props'][$op[1]] = self::UNSURE;
                    }

                    break;

                case BodyCompiler::INSTANCE_BRANCH:
                    $is_instance = $this->isInstance($op[1]);

                    if ($is_instance === null) {
                        $state = $this->merge(
                            $this->run($op[2], $state, $frame),
                            $this->run($op[3], $state, $frame),
                        );
                    } else {
                        $state = $this->run($op[$is_instance ? 2 : 3], $state, $frame);
                    }

                    break;

                case BodyCompiler::CALL:
                    $state = $this->call($op[1], $op[3], $frame, $state);

                    break;

                case BodyCompiler::STATIC_CALL:
                    $state = $this->callStatic($op[1], $op[2], $op[4], $frame, $state);

                    break;

                case BodyCompiler::FUNCTION_CALL:
                    $state = $this->callFunction($op[1], $op[2], $op[3], $state);

                    break;

                case BodyCompiler::BRANCH:
                    $ends = null;

                    foreach ($op[1] as $branch) {
                        $ends = $this->merge($ends, $this->run($branch, $state, $frame));
                    }

                    $state = $ends;

                    break;

                case BodyCompiler::LOOP:
                    [$breaks, $continues] = [$frame->breaks, $frame->continues];
                    $frame->breaks = $frame->continues = null;
                    $end = $this->run($op[1], $state, $frame);
                    $end = $this->merge($end, $frame->continues);
                    $end = $this->merge($end, $frame->breaks);
                    $state = $this->merge($state, $end);
                    [$frame->breaks, $frame->continues] = [$breaks, $continues];

                    break;

                case BodyCompiler::SWITCH:
                    $state = $this->runSwitch($op[1], $op[2], $state, $frame);

                    break;

                case BodyCompiler::TRY:
                    $state = $this->runTry($op, $state, $frame);

                    break;

                case BodyCompiler::CLOSURE:
                    $closure_frame = $frame->forClosure();
                    $end = $this->merge($this->run($op[1], $state, $closure_frame), $closure_frame->returns);

                    // what a closure sets is not followed out of it
                    foreach ($end['props'] ?? [] as $name => $set) {
                        if ($set !== $state['props'][$name]) {
                            $state['props'][$name] = self::UNSURE;
                        }
                    }

                    break;

                case BodyCompiler::RETURN:
                    $frame->returns = $this->merge($frame->returns, $state);
                    $state = null;

                    break;

                case BodyCompiler::THROW:
                    $state = null;

                    break;

                case BodyCompiler::BREAK:
                    $frame->breaks = $this->merge($frame->breaks, $state);
                    $state = null;

                    break;

                case BodyCompiler::CONTINUE:
                    $frame->continues = $this->merge($frame->continues, $state);
                    $state = null;

                    break;

                case BodyCompiler::DYNAMIC_READ:
                    foreach ($state['props'] as $name => $set) {
                        if ($set !== self::YES) {
                            $this->read('{' . $name . '}' . $op[1], $set, $frame);
                        }
                    }

                    break;

                case BodyCompiler::DYNAMIC_WRITE:
                    $id = strtolower($frame->code_class) . ':' . $op[1];
                    $this->wrote_dynamically = true;

                    if (self::$dynamic_writes_by_name[$id] ?? true) {
                        foreach ($state['props'] as $name => $set) {
                            if ($set === self::NO) {
                                $state['props'][$name] = self::UNSURE;
                            }
                        }
                    }

                    break;

                default:
                    $this->doubt = (string) $op[1];

                    return $state;
            }

            if ($state === null) {
                return null;
            }
        }

        return $state;
    }

    /**
     * @param array<int, mixed> $op
     * @param State $state
     * @return self::YES|self::UNSURE
     */
    private function assign(array $op, array $state, Frame $frame): int
    {
        // the value may be that of a property that is not set
        foreach ($op[3] as $name) {
            if (($state['props'][$name] ?? self::YES) !== self::YES) {
                return self::UNSURE;
            }
        }

        if ($op[5] || ($op[4] && $frame->has_read_unset)) {
            return self::UNSURE;
        }

        return $this->takes_assignment[$frame->self . '$' . $op[1]]
            ??= $this->takesAssignment($op[1], $frame->self)
                ? self::YES
                : self::UNSURE;
    }

    /**
     * Whether `$this->property = ...` in the code of the class writes the property that the constructor has to set
     */
    private function takesAssignment(string $name, string $code_class): bool
    {
        $declaring_class = $this->class_storage->declaring_property_ids[$name] ?? null;
        $code_storage = $this->codebase->classlike_storage_provider->get($code_class);
        $code_declaring_class = $code_storage->declaring_property_ids[$name] ?? null;

        if ($declaring_class === null || $code_declaring_class === null) {
            return false;
        }

        $property = $this->codebase->classlike_storage_provider->get($code_declaring_class)->properties[$name] ?? null;

        if ($property === null || $property->hook_get !== null || $property->hook_set !== null) {
            return false;
        }

        if (strtolower($declaring_class) === strtolower($code_declaring_class)) {
            return true;
        }

        // the names are all that the complete pass looks at, except for a private property
        return $this->codebase->classlike_storage_provider->get($declaring_class)->properties[$name]->visibility
            !== ClassLikeAnalyzer::VISIBILITY_PRIVATE;
    }

    /** @param lowercase-string $name */
    private function checkMethod(string $name, Frame $frame): void
    {
        $this->uses_members_of_the_class = $this->uses_members_of_the_class
            || (isset($this->class_storage->declaring_method_ids[$name])
                && !isset($this->codebase->classlike_storage_provider->get($frame->self)->declaring_method_ids[$name]));
    }

    private function checkRead(string $name, Frame $frame): void
    {
        $this->reads_written_elsewhere = $this->reads_written_elsewhere
            || ($this->writers[$name] ?? $frame->id) !== $frame->id;
        $class_name = $this->codebase->classlike_storage_provider->get($frame->code_class)
            ->declaring_property_ids[$name] ?? null;

        $this->reads_untyped = $this->reads_untyped
            || ($class_name !== null
                && $this->codebase->classlike_storage_provider->get($class_name)->properties[$name]->type === null);
    }

    private function read(string $read, int $set, Frame $frame): void
    {
        $frame->has_read_unset = true;

        // only a constructor reports it
        if ($frame->is_constructor) {
            $this->reads[$frame->id][$read . ':' . $set . ($this->wrote_dynamically ? '*' : '')] = true;
        }
    }

    /**
     * @param State|null $a
     * @param State|null $b
     * @return State|null
     */
    private function merge(?array $a, ?array $b): ?array
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        foreach ($b['props'] as $name => $set) {
            // the types may tell that one of them never happens
            if ($a['props'][$name] !== $set) {
                $a['props'][$name] = self::UNSURE;
            }
        }

        foreach ($a['visited'] as $id => $always) {
            $a['visited'][$id] = $always && ($b['visited'][$id] ?? false);
        }

        foreach ($b['visited'] as $id => $_) {
            $a['visited'][$id] ??= false;
        }

        return $a;
    }

    /**
     * @param list<array{list<array<int, mixed>>, list<array<int, mixed>>}> $cases
     * @param State $state
     * @return State|null
     */
    private function runSwitch(array $cases, bool $has_default, array $state, Frame $frame): ?array
    {
        $breaks = $frame->breaks;
        $frame->breaks = null;
        $continues = $frame->continues;
        $frame->continues = null;
        $fallthrough = null;

        foreach ($cases as [$condition, $stmts]) {
            $start = $this->run($condition, $state, $frame) ?? $state;
            $fallthrough = $this->run($stmts, $this->merge($start, $fallthrough) ?? $start, $frame);
        }

        $end = $this->merge($fallthrough, $frame->breaks);
        $end = $this->merge($end, $frame->continues);
        $frame->breaks = $breaks;
        $frame->continues = $continues;

        return $has_default ? $end : $this->merge($state, $end);
    }

    /**
     * @param array<int, mixed> $op
     * @param State $state
     * @return State|null
     */
    private function runTry(array $op, array $state, Frame $frame): ?array
    {
        $outer = [$frame->returns, $frame->breaks, $frame->continues];

        if ($op[3] !== null) {
            $frame->returns = $frame->breaks = $frame->continues = null;
        }

        $end = $this->run($op[1], $state, $frame);

        // what the block set, or not, when it throws
        $thrown = $this->merge($state, $end);
        $thrown = $this->merge($thrown, $frame->returns);

        if ($op[2] !== [] && $thrown !== null) {
            foreach (self::getAssigned($op[1]) as $name => $_) {
                if (($thrown['props'][$name] ?? null) === self::NO) {
                    $thrown['props'][$name] = self::UNSURE;
                }
            }
        }

        foreach ($op[2] as $catch) {
            $end = $this->merge($end, $this->run($catch, $thrown ?? $state, $frame));
        }

        if ($op[3] === null) {
            return $end;
        }

        $before = [$frame->returns, $frame->breaks, $frame->continues];
        [$frame->returns, $frame->breaks, $frame->continues] = $outer;

        // the finally block runs for each way out
        foreach ($before as $i => $exit) {
            if ($exit === null) {
                continue;
            }

            $exit = $this->run($op[3], $exit, $frame);

            if ($i === 0) {
                $frame->returns = $this->merge($frame->returns, $exit);
            } elseif ($i === 1) {
                $frame->breaks = $this->merge($frame->breaks, $exit);
            } else {
                $frame->continues = $this->merge($frame->continues, $exit);
            }
        }

        if ($end === null) {
            $this->run($op[3], $thrown ?? $state, $frame);

            return null;
        }

        return $this->run($op[3], $end, $frame);
    }

    /**
     * @param list<array<int, mixed>> $ops
     * @return array<string, true>
     */
    private static function getAssigned(array $ops): array
    {
        $assigned = [];

        foreach ($ops as $op) {
            if ($op[0] === BodyCompiler::ASSIGN) {
                $assigned[$op[1]] = true;
            } elseif ($op[0] === BodyCompiler::BRANCH) {
                foreach ($op[1] as $branch) {
                    $assigned += self::getAssigned($branch);
                }
            } elseif ($op[0] === BodyCompiler::LOOP) {
                $assigned += self::getAssigned($op[1]);
            } elseif ($op[0] === BodyCompiler::SWITCH) {
                foreach ($op[1] as [, $stmts]) {
                    $assigned += self::getAssigned($stmts);
                }
            } elseif ($op[0] === BodyCompiler::TRY) {
                $assigned += self::getAssigned($op[1]);

                foreach ($op[2] as $catch) {
                    $assigned += self::getAssigned($catch);
                }

                $assigned += self::getAssigned($op[3] ?? []);
            }
        }

        return $assigned;
    }

    /**
     * A call of a method on `$this`, as CallAnalyzer::collectSpecialInformation() follows it
     *
     * @param list<array{string, int|string}> $arguments
     * @param State $state
     * @return State|null
     */
    private function call(string $name, array $arguments, Frame $frame, array $state): ?array
    {
        $name_lc = strtolower($name);
        $this->checkMethod($name_lc, $frame);
        $methods = $this->codebase->methods;
        $storages = $this->codebase->classlike_storage_provider;

        $in_trait_of_self = $frame->is_trait
            && isset($storages->get($frame->self)->used_traits[strtolower($frame->code_class)]);
        $method_id = new MethodIdentifier($frame->code_class, $name_lc);
        $declaring_method_id = $methods->getDeclaringMethodId($method_id);
        $source_appearing_method_id = $methods->getAppearingMethodId($method_id);
        $method_id = $methods->getCalledMethodId(
            $this->class_storage->name,
            $name_lc,
            $in_trait_of_self ? $frame->self : $frame->code_class,
            false,
        );
        $declaring_method_id = $methods->getDeclaringMethodId($method_id) ?? $declaring_method_id;

        if ($declaring_method_id === null || !$methods->hasStorage($declaring_method_id)) {
            foreach ($arguments as [$property]) {
                if (($state['props'][$property] ?? null) === self::NO) {
                    $state['props'][$property] = self::UNSURE;
                }
            }

            return $state;
        }

        $storage = $methods->getStorage($declaring_method_id);
        $state = $this->passArguments($storage, $arguments, $state);
        $this->called[strtolower((string) $declaring_method_id)] = true;
        $this->called_on[(string) $method_id] = $method_id;
        $this->decisions[] = $declaring_method_id . (isset($state['visited'][(string) $declaring_method_id]) ? '' : '*');
        $follows = !$frame->is_closure
            && $frame->method_name !== $name
            && ($frame->self === $frame->code_class
                || $this->codebase->classlikes->classExtends($frame->self, $frame->code_class)
                || $in_trait_of_self);
        $id = (string) $declaring_method_id;

        if (!$follows || ($state['visited'][$id] ?? false)) {
            return self::neverReturns($storage) ? null : $state;
        }

        $maybe_visited = isset($state['visited'][$id]);
        $state['visited'][$id] = true;
        $appearing_in_self = $methods->getAppearingMethodId(new MethodIdentifier($frame->self, $name_lc));
        $is_final = $storage->final
            || ($appearing_in_self !== null
                && strtolower($appearing_in_self->fq_class_name) === strtolower($frame->self)
                && $storages->get($frame->self)->final);
        $visibility = $storage->visibility;
        $appearing_method_id = $methods->getAppearingMethodId($method_id) ?? $source_appearing_method_id;

        if ($name !== $declaring_method_id->method_name) {
            $aliasing_method_id = $methods->getAppearingMethodId($method_id);

            if ($aliasing_method_id !== null) {
                $appearing_storage = $storages->get($aliasing_method_id->fq_class_name);
                $is_final = $is_final || isset($appearing_storage->trait_final_map[$name_lc]);
                $visibility = $appearing_storage->trait_visibility_map[$name_lc] ?? $visibility;
            }
        }

        if ($storage->is_static
            || (!($this->follows_nonprivate && !$in_trait_of_self)
                && $visibility !== ClassLikeAnalyzer::VISIBILITY_PRIVATE
                && !$is_final)
        ) {
            $this->decisions[] = 'not followed';

            return self::neverReturns($storage) ? null : $state;
        }

        $method_class = $appearing_method_id?->fq_class_name ?? $declaring_method_id->fq_class_name;

        $is_own_context = $method_class === $frame->code_class;
        $end = $this->follow(
            new MethodIdentifier($method_class, $name_lc),
            $is_own_context ? $frame->self : $method_class,
            $is_own_context,
            $frame,
            $state,
        );

        if (self::neverReturns($storage)) {
            return null;
        }

        return $maybe_visited ? $this->merge($state, $end) : $end;
    }

    /**
     * A static call that may run on `$this`, as ExistingAtomicStaticCallAnalyzer::collectInitializations() follows it
     *
     * @param list<array{string, int|string}> $arguments
     * @param State $state
     * @return State|null
     */
    private function callStatic(string $class, string $name, array $arguments, Frame $frame, array $state): ?array
    {
        $name_lc = strtolower($name);
        $classlikes = $this->codebase->classlikes;
        $methods = $this->codebase->methods;
        $storages = $this->codebase->classlike_storage_provider;

        $is_static = $class === 'static';

        if ($class === 'self') {
            $class = $frame->self;
        } elseif ($class === 'static') {
            $this->checkMethod($name_lc, $frame);
            $class = $this->class_storage->name;
        } elseif ($class === 'parent') {
            $class = $storages->get($frame->self)->parent_class;
        }

        if ($name_lc !== '__construct' && $class !== null && strtolower($class) === strtolower($frame->self)) {
            $is_own_call = true;
        } else {
            $is_own_call = $is_static && $name_lc !== '__construct';
        }

        if ($class === null || !$storages->has(strtolower($classlikes->getUnAliasedName($class)))) {
            $this->doubt = 'unknown class ' . ($class ?? 'parent');

            return $state;
        }

        $class = $classlikes->getUnAliasedName($class);
        $class_storage = $storages->get($class);

        if ($class_storage->is_trait && isset($storages->get($frame->self)->used_traits[strtolower($class)])) {
            $class = $frame->self;
            $class_storage = $storages->get($class);
        }

        $method_id = new MethodIdentifier($class_storage->name, $name_lc);
        $declaring_method_id = $methods->getDeclaringMethodId($method_id);
        $storage = $declaring_method_id !== null && $methods->hasStorage($declaring_method_id)
            ? $methods->getStorage($declaring_method_id)
            : null;

        if ($declaring_method_id === null || $storage === null) {
            foreach ($arguments as [$property]) {
                if (($state['props'][$property] ?? null) === self::NO) {
                    $state['props'][$property] = self::UNSURE;
                }
            }

            return $state;
        }

        if ($is_own_call && !$storage->is_static) {
            // it runs as a call on `$this`
            $this->doubt = 'static call of an instance method';

            return $state;
        }

        $state = $this->passArguments($storage, $arguments, $state);
        $this->called[strtolower((string) $declaring_method_id)] = true;
        $this->called_on[(string) $method_id] = $method_id;
        $this->decisions[] = '::' . $declaring_method_id;

        if ($name === '__construct' && $classlikes->classExtends($frame->self, $class_storage->name)) {
            $constructor_storage = $storages->get($declaring_method_id->fq_class_name);

            $self_storage = $storages->get($frame->self);

            foreach ($constructor_storage->properties as $property_name => $property_storage) {
                if ($property_storage->is_promoted
                    && isset($state['props'][$property_name])
                    && StaticCallAnalyzer::isPropertyOf($self_storage, $property_name, $constructor_storage)
                ) {
                    $state['props'][$property_name] = self::YES;
                }
            }
        }

        if ($name === '__construct' && $storages->get($declaring_method_id->fq_class_name)->stubbed) {
            return $this->runStubbedConstructor($declaring_method_id->fq_class_name, $frame, $state);
        }

        $appearing_method_id = $methods->getAppearingMethodId($method_id);

        if (!$class_storage->user_defined
            || $storage->is_static
            || $appearing_method_id === null
            || !$classlikes->classExtends($frame->self, $appearing_method_id->fq_class_name)
            || ($state['visited'][(string) $appearing_method_id] ?? false)
        ) {
            return self::neverReturns($storage) ? null : $state;
        }

        $id = (string) $appearing_method_id;
        $maybe_visited = isset($state['visited'][$id]);
        $state['visited'][$id] = true;

        $decisions = $this->decisions;
        $this->decisions = [];
        $end = $this->follow($appearing_method_id, $appearing_method_id->fq_class_name, false, $frame, $state);

        if ($name === '__construct' && $end !== null) {
            $key = $id . ($this->follows_nonprivate ? ' ' : '! ') . $this->describeProperties($appearing_method_id->fq_class_name, $state) . ' '
                . implode(' ', $this->decisions);
            $this->runs[$id] = array_key_exists($id, $this->runs) ? null : $key;

            foreach (self::$learned[$key] ?? [] as $property_name => $is_set) {
                if (($end['props'][$property_name] ?? null) === self::UNSURE) {
                    $end['props'][$property_name] = $is_set ? self::YES : self::NO;
                }
            }
        }

        $this->decisions = [...$decisions, ...$this->decisions];

        return $maybe_visited ? $this->merge($state, $end) : $end;
    }

    /**
     * The constructor of a built-in class, which sets the properties of its class and of those it extends (see
     * StaticCallAnalyzer::markInitializedByAncestorConstructor())
     *
     * @param State $state
     * @return State
     */
    private function runStubbedConstructor(string $class, Frame $frame, array $state): array
    {
        $storages = $this->codebase->classlike_storage_provider;
        $constructor_storage = $storages->get($class);

        if ($constructor_storage->location !== null
            && ClassAnalyzer::hasStubbedUserlandConstructor($constructor_storage, $this->codebase->config)
        ) {
            $this->doubt = 'stubbed constructor';

            return $state;
        }

        $self_storage = $storages->get($frame->self);

        foreach ([$constructor_storage->name, ...$constructor_storage->parent_classes] as $class_name) {
            $ancestor_storage = $storages->get($class_name);

            if (!$ancestor_storage->stubbed) {
                break;
            }

            foreach (ClassAnalyzer::getWithUsedTraits($this->codebase, $ancestor_storage) as $declaring_storage) {
                foreach ($declaring_storage->properties as $name => $property) {
                    if (!$property->is_static
                        && isset($state['props'][$name])
                        && StaticCallAnalyzer::isPropertyOf($self_storage, $name, $declaring_storage)
                    ) {
                        $state['props'][$name] = self::YES;
                    }
                }
            }
        }

        return $state;
    }

    /**
     * All that the code of the class can see of the properties
     *
     * @param State $state
     */
    private function describeProperties(string $class, array $state): string
    {
        $storages = $this->codebase->classlike_storage_provider;
        $description = '';

        foreach ($storages->get($class)->appearing_property_ids as $name => $_) {
            $declaring_class = $this->class_storage->declaring_property_ids[$name] ?? null;

            if ($declaring_class === null || !isset($state['props'][$name])) {
                continue;
            }

            $property = $storages->get($declaring_class)->properties[$name];
            $description .= $name . ':' . $state['props'][$name] . ':' . $property->visibility . ':'
                . ($property->type?->getId() ?? '') . ($property->type?->from_docblock === true ? 'd' : '') . ';';
        }

        return $description;
    }

    /** The types of the properties of the class that the class that runs its code declares again */
    private function describeRedeclaredProperties(string $class): string
    {
        if (isset($this->redeclared_by_class[$class])) {
            return $this->redeclared_by_class[$class];
        }

        $storages = $this->codebase->classlike_storage_provider;
        $description = '';

        foreach ($storages->get($class)->declaring_property_ids as $name => $declaring_class) {
            $redeclaring_class = $this->class_storage->declaring_property_ids[$name] ?? $declaring_class;

            if ($redeclaring_class !== $declaring_class) {
                $type = $storages->get($redeclaring_class)->properties[$name]->type;
                $type_id = $type?->getId() ?? '';
                $description .= $name . ':' . $type_id . ';';
                $this->uses_members_of_the_class = $this->uses_members_of_the_class
                    || ($type?->hasObjectType() === true
                        && $type_id !== $storages->get($declaring_class)->properties[$name]->type?->getId());
            }
        }

        return $this->redeclared_by_class[$class] = $description;
    }

    /** Whether `$this` is an instance of the class, null if it may be one in a subclass */
    private function isInstance(string $class): ?bool
    {
        $is_instance = $this->findIsInstance($class);
        $this->decisions[] = $class . '=' . ($is_instance === null ? '?' : (int) $is_instance);

        return $is_instance;
    }

    private function findIsInstance(string $class): ?bool
    {
        $class = $this->codebase->classlikes->getUnAliasedName($class);

        if (!$this->codebase->classlike_storage_provider->has(strtolower($class))) {
            $this->doubt = 'unknown class ' . $class;

            return null;
        }

        if (strtolower($class) === strtolower($this->class_storage->name)
            || $this->codebase->classExtendsOrImplements($this->class_storage->name, $class)
        ) {
            return true;
        }

        return $this->class_storage->final ? false : null;
    }

    /**
     * @param State $state
     * @return State|null
     */
    private function follow(
        MethodIdentifier $method_id,
        string $self,
        bool $is_own_context,
        Frame $frame,
        array $state,
    ): ?array {
        $methods = $this->codebase->methods;
        $storages = $this->codebase->classlike_storage_provider;

        if (!$is_own_context && !$storages->get($method_id->fq_class_name)->user_defined) {
            return $state;
        }

        $called_method_id = $methods->getDeclaringMethodId(new MethodIdentifier($self, $method_id->method_name));

        if ($called_method_id === null) {
            return $state;
        }

        $declaring_storage = $storages->get($called_method_id->fq_class_name);

        if ($declaring_storage->stubbed) {
            $this->doubt = 'stubbed method';

            return $state;
        }

        $is_trait = $declaring_storage->is_trait;

        if (!$is_trait && strtolower($declaring_storage->name) !== strtolower($method_id->fq_class_name)) {
            return $state;
        }

        if ($frame->depth > self::MAX_DEPTH) {
            $this->doubt = 'too deep';

            return $state;
        }

        $body = $this->getBody($called_method_id);

        if ($body === null) {
            // an abstract method
            return $state;
        }

        $body_frame = new Frame(
            $self,
            $declaring_storage->name,
            $is_trait,
            $body[0],
            strtolower((string) $called_method_id),
            $frame->depth + 1,
        );
        $is_own = strtolower($self) === strtolower($this->class_storage->name);
        $this->followed[$body_frame->id] = ($this->followed[$body_frame->id] ?? true) && $is_own;

        if (!$is_own) {
            $this->redeclared[$body_frame->id] = $this->describeRedeclaredProperties($self);
        }

        $visited = $state['visited'];
        $written = $this->written;
        $this->written = [];
        $end = $this->run($body[1], $state, $body_frame);
        $end = $end === null ? $body_frame->returns : $this->merge($end, $body_frame->returns);

        if ($end === null) {
            // the code after the call isn't dead unless the method is declared to never return
            $end = $state;

            foreach ($is_own_context ? $this->written : $end['props'] as $name => $_) {
                $end['props'][$name] = self::UNSURE;
            }
        }

        $this->written += $written;

        if ($end !== null && !$is_own_context) {
            $end['visited'] = $visited;
        }

        return $end;
    }

    /**
     * @param list<array{string, int|string}> $arguments
     * @param State $state
     * @return State
     */
    private function passArguments(FunctionLikeStorage $storage, array $arguments, array $state): array
    {
        $has_assertions = $storage->assertions !== []
            || $storage->if_true_assertions !== []
            || $storage->if_false_assertions !== [];

        foreach ($arguments as [$property, $offset]) {
            if (($state['props'][$property] ?? null) !== self::NO) {
                continue;
            }

            $param = null;

            if (is_int($offset)) {
                $param = $storage->params[$offset] ?? null;

                if ($param === null && $storage->params !== []) {
                    $last_param = $storage->params[count($storage->params) - 1];
                    $param = $last_param->is_variadic ? $last_param : null;
                }
            } else {
                foreach ($storage->params as $named_param) {
                    if ($named_param->name === $offset) {
                        $param = $named_param;
                    }
                }
            }

            if ($has_assertions || $param === null || $param->by_ref) {
                $state['props'][$property] = self::UNSURE;
            }
        }

        if ($has_assertions && $storage instanceof MethodStorage) {
            foreach ([$storage->assertions, $storage->if_true_assertions, $storage->if_false_assertions] as $assertions) {
                foreach ($assertions as $assertion) {
                    if (!str_starts_with((string) $assertion->var_id, '$this->')) {
                        continue;
                    }

                    foreach ($state['props'] as $name => $set) {
                        if ($set === self::NO) {
                            $state['props'][$name] = self::UNSURE;
                        }
                    }
                }
            }
        }

        return $state;
    }

    private static function neverReturns(FunctionLikeStorage $storage): bool
    {
        return ($storage->return_type ?? $storage->signature_return_type)?->isNever() === true;
    }

    /**
     * @param list<array{string, int|string}> $arguments
     * @param State $state
     * @return State|null
     */
    private function callFunction(string $name, string $short_name, array $arguments, array $state): ?array
    {
        $storage = null;

        foreach ([$name, $short_name] as $function_id) {
            if ($function_id === '') {
                continue;
            }

            try {
                $storage = $this->codebase->functions->getStorageForSymbolLookup($function_id, null);

                break;
            } catch (UnexpectedValueException) {
            }
        }

        if ($storage === null) {
            foreach ($arguments as [$property]) {
                if (($state['props'][$property] ?? null) === self::NO) {
                    $state['props'][$property] = self::UNSURE;
                }
            }

            return $state;
        }

        return self::neverReturns($storage) ? null : $this->passArguments($storage, $arguments, $state);
    }

    /**
     * Why a complete pass has to follow the methods of other classes that this interpretation followed: none did
     * with the same properties read before they are set, or it didn't end as expected
     */
    public function getUncovered(): ?string
    {
        foreach ($this->followed as $id => $is_own) {
            if (isset(self::$distrusted[$id])) {
                return 'distrusted ' . $id;
            }

            $reads = $this->reads[$id] ?? [];

            if ($is_own && $reads === []) {
                continue;
            }

            if (!isset(self::$covered[$id][self::getReadsKey($reads) . ($this->redeclared[$id] ?? '')])) {
                return ($is_own ? 'read ' : 'uncovered ') . $id;
            }
        }

        return null;
    }

    public function cover(): void
    {
        foreach ($this->runs as $id => $key) {
            $are_set = self::$recorded_runs[$id] ?? null;

            if ($key !== null && $are_set !== null) {
                self::$learned[$key] = array_intersect_key(
                    $are_set,
                    $this->codebase->classlike_storage_provider
                        ->get(explode('::', $id)[0])->appearing_property_ids,
                );
            }
        }

        foreach ($this->followed as $id => $_) {
            self::$covered[$id][self::getReadsKey($this->reads[$id] ?? []) . ($this->redeclared[$id] ?? '')] = true;
        }
    }

    public function distrust(): void
    {
        foreach ($this->followed as $id => $_) {
            self::$distrusted[$id] = true;
        }
    }

    /**
     * @param array<string, true> $reads
     * @psalm-pure
     */
    private static function getReadsKey(array $reads): string
    {
        ksort($reads);

        return serialize($reads);
    }
}

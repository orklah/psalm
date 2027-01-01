<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Closure;
use PhpToken;
use Psalm\CodeLocation;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Codebase\TaintJournal;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterClassLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterClassLikeVisitInterface;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeFileAnalysisInterface;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeStorage;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Union;
use Throwable;

use function array_all;
use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function array_values;
use function class_implements;
use function count;
use function get_object_vars;
use function hash;
use function implode;
use function in_array;
use function is_array;
use function is_object;
use function is_scalar;
use function is_string;
use function json_encode;
use function ksort;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function serialize;
use function spl_object_id;
use function str_contains;
use function str_replace;
use function strrpos;
use function strstr;
use function strtolower;
use function substr;
use function trim;

use const T_CLASS;
use const T_COMMENT;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOC_COMMENT;
use const T_DOUBLE_COLON;
use const T_ENCAPSED_AND_WHITESPACE;
use const T_EVAL;
use const T_GLOBAL;
use const T_INCLUDE;
use const T_INCLUDE_ONCE;
use const T_NAME_FULLY_QUALIFIED;
use const T_NAME_QUALIFIED;
use const T_NAME_RELATIVE;
use const T_NEW;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_REQUIRE;
use const T_REQUIRE_ONCE;
use const T_RETURN;
use const T_STATIC;
use const T_STRING;
use const T_VARIABLE;
use const T_WHITESPACE;

/**
 * Gives a class the nodes of the body of a trait without analyzing it again, when the body sees the same of the class
 * as of one it was analyzed for: the members it names, as they are declared, and the ancestors if it hands the object
 * over. The issues that name the class are given to the other one too.
 *
 * @internal
 * @psalm-type Names = array{method: array<string, true>, property: array<string, true>, constant: array<string, true>, class: array<string, true>, import: array<string, true>, own: array<string, true>, escape: array<string, true>}
 */
final class TraitBodyReplays
{
    /**
     * The hooks whose result only depends on the class of an expression through its type, ancestors and members, with the
     * methods and properties whose use they make depend on the class or on earlier code. Any other hook turns this off.
     */
    private const CLASS_INDEPENDENT_HOOKS = [
        'Psalm\\Internal\\Provider\\AddRemoveTaints\\HtmlFunctionTainter' => [],
        'Psalm\\Internal\\Provider\\AddRemoveTaints\\JsonFunctionTainter' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Application\\BootstrapAppIncludeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Application\\ContainerHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Application\\OffsetHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Auth\\AuthFunctionHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Auth\\AuthMethodHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Auth\\AuthenticatedUserScopeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Auth\\GuardHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Auth\\RequestHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Cache\\CacheManagerReturnTypeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionFilterHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionFlattenHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionGroupByKeyByHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionMakeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionPluckHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\CollectionReindexAllHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\EmptyCollectionLookupIssueHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\HigherOrderCollectionProxyHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Collections\\NestedEloquentCollectionBoundHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Config\\ConfigRepositoryMethodHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Console\\CommandArgumentHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\BelongsToManyWithPivotHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\BuilderAggregateHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\BuilderPluckHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\BuilderScopeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\BuilderValueHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\CustomCollectionHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\FactoryCountTypeProvider' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\FreshTimestampHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelAggregateLoadHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelAttributeTaintSourceHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelBuilderMixinHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelFactoryMethodTypeProvider' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelMethodHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\ModelRelationMissingTypeArgumentsHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\RelationCallbackParamsHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Eloquent\\WhereColumnTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Facades\\AppFacadeMakeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Facades\\DateFacadeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Filesystem\\StorageHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\CacheHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\ConfigHelperHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\EnvHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\LiteralHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\NowTodayHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\PathHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Helpers\\TapHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Http\\InsecureCookieHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Http\\ResponseFactoryTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Http\\StreamDownloadCallbackHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Jobs\\DispatchableHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Magic\\MacroHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Magic\\MethodForwardingHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Process\\ProcessArgvTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Producers\\ProducerReturnTypeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\References\\IndirectMethodReferenceHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\ModelMakeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\NoEnvOutsideConfigHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\UndefinedBuilderMethodHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\UndefinedModelRelationHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\UnexpectedValidationRuleParameterHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Rules\\UnknownModelAttributeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Session\\SessionArrayTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ArrGetHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ArrPluckHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ArrSubsetHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ConditionableCallbackParamsHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ConditionableWhenHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Support\\ManagerDriverHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Taint\\JsonEncodeTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Taint\\NamedArgumentTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Translations\\TranslationKeyHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Validation\\InlineValidateRulesCollector' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Validation\\ValidatedTypeHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Validation\\ValidationTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Validation\\ValidatorMakeTaintHandler' => [],
        'Psalm\\LaravelPlugin\\Handlers\\Views\\MissingViewHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\AiTemplateVariablesHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ConsoleHandler' => ['addargument', 'addoption', 'getargument', 'getoption', 'setdefinition'],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ContainerDependencyHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ContainerHandler' => ['get', 'getparameter'],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\FrameworkCallsHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\HeaderBagHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\InsecureCookieHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ServiceLocatorHandler' => ['container', 'get', 'has'],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ValidatorRegexTaintHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Provider\\FormGetErrorsReturnTypeProvider' => [],
        'Psalm\\SymfonyPsalmPlugin\\Twig\\AnalyzedTemplatesTainter' => [],
    ];

    /** The events that aren't about the code of a body: what their hooks tell of a class is in its storage */
    private const EVENTS_OUT_OF_BODIES = [
        AfterAnalysisInterface::class => true,
        AfterClassLikeAnalysisInterface::class => true,
        AfterClassLikeVisitInterface::class => true,
        AfterCodebasePopulatedInterface::class => true,
        AfterFileAnalysisInterface::class => true,
        BeforeFileAnalysisInterface::class => true,
    ];

    // the rest of the context says what the analysis is for
    private const IGNORED_CONTEXT = [
        'self' => true,
        'include_location' => true,
        'vars_in_scope' => true,
        'vars_possibly_in_scope' => true,
        // the types of closures analyzed, by closure
        'analysed_closures' => true,
        'constants' => true,
    ];

    /** The different answers of classes a body is analyzed for, at most: then it is for each class */
    private const MAX_JOURNALS = 12;

    /** What a body may see of a class without naming it */
    private const FIELDS = [
        'abstract',
        'final',
        'final_from_docblock',
        'sealed_properties',
        'sealed_methods',
        'taint_specialize',
        'inherits_taint_specialize',
        'taint_property_bag',
        'cli_only',
        'cli_only_instances',
        'cli_only_loaded',
        'mixin_declaring_fqcln',
        'namedMixins',
        'templatedMixins',
        'template_types',
        'template_extended_params',
    ];

    /** What describe() leaves out */
    private const IGNORED_DECLARATION = [
        'defining_fqcln' => true,
        'description' => true,
        'return_type_description' => true,
        'cased_name' => true,
        'suppressed_issues' => true,
        'docblock_suppressed_issues' => true,
        'docblock_issues' => true,
        'unused_docblock_parameters' => true,
        'called_function_like_ids' => true,
        'has_visitor_issues' => true,
        'attributes' => true,
        'overridden_somewhere' => true,
        'own_signature' => true,
        'public_api' => true,
    ];

    /** The methods PHP calls for a member that isn't there */
    private const MAGIC_METHODS = [
        '__get' => true,
        '__set' => true,
        '__isset' => true,
        '__unset' => true,
        '__call' => true,
        '__callstatic' => true,
    ];

    /** Tests turn it off to compare */
    public static bool $is_enabled = true;

    /** For tests */
    public static int $replay_count = 0;

    private static ?int $graph_id = null;

    /** Whether a hook of the run may depend on the class */
    private static bool $has_other_hooks = false;

    /**
     * By body and what it may see without looking it up: the journals and the answers to their lookups
     *
     * @var array<string, list<array{TaintJournal, string, ClassLikeStorage}>>
     */
    private static array $journals = [];

    /** @var array<int, string> by the id of the storage of a member */
    private static array $declarations = [];

    /** @var array<string, ?string> by class */
    private static array $class_keys = [];

    /** @var array<string, Names|null> */
    private static array $names_of_methods = [];

    /**
     * Runs the analysis of a method of a trait for $class_storage, or does what it would
     *
     * @param Closure(): void $analyze
     */
    public static function analyze(
        TraitAnalyzer $source,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
        string $method_id,
        Context $context,
        Closure $analyze,
    ): void {
        if (self::$depth > 0) {
            self::analyzeX($source, $method_storage, $class_storage, $method_id, $context, $analyze);
            return;
        }
        ++self::$depth;
        self::$outcome = '?';
        TaintJournal::$why = null;
        $id = $method_storage->location?->getHash() ?? '';
        $first = !isset(self::$seen[$id]);
        self::$seen[$id] = true;
        $t = hrtime(true);
        try {
            self::analyzeX($source, $method_storage, $class_storage, $method_id, $context, $analyze);
        } finally {
            --self::$depth;
            $k = ($first ? 'FIRST ' : 'again ') . self::$outcome . ' ' . (TaintJournal::$why ?? '');
            self::$times[$k] ??= [0, 0];
            self::$times[$k][0] += hrtime(true) - $t;
            ++self::$times[$k][1];
        }
    }

    private static int $depth = 0;
    /** @var array<string, array> */
    private static array $class_fields = [];
    private static string $outcome = '';
    /** @var array<string, true> */
    private static array $seen = [];
    /** @var array<string, array{int, int}> */
    private static array $times = [];
    /** @var array<string, list<string>> */
    private static array $parts = [];

    public static function dump(): void
    {
        uasort(self::$times, static fn(array $a, array $b): int => $b[0] <=> $a[0]);
        foreach (array_slice(self::$times, 0, 80, true) as $k => [$t, $n]) {
            fprintf(STDERR, "STATS\t%.3f\t%d\t%s\n", $t / 1e9, $n, $k);
        }
    }

    public static function analyzeX(
        TraitAnalyzer $source,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
        string $method_id,
        Context $context,
        Closure $analyze,
    ): void {
        // in the body of a class in the one being analyzed, whose journal has it
        if (TaintJournal::$current !== null) {
            $analyze();

            return;
        }

        $codebase = $source->getCodebase();
        $names = self::canBeSummarized($codebase, $source, $method_storage, $class_storage)
            ? self::getNamesOf($codebase, $method_storage)
            : null;
        $context_key = $names === null ? null : self::getContextKey($context, $class_storage, $names);

        if ($names === null || $context_key === null) {
            self::$outcome = !self::isAvailable($codebase, $class_storage) ? 'unavailable' . (self::$has_other_hooks ? ' hooks' : '') : (!self::canBeSummarized($codebase, $source, $method_storage, $class_storage) ? 'cannot ' . (IssueBuffer::isRecording() ? 'recording' : ($method_storage->cased_name === '__construct' ? 'constructor' : 'suffix')) : ($names === null ? 'dynamic' : 'context'));
            $analyze();

            return;
        }

        $class_key = self::isNamedIn($class_storage, $names) ? null : self::getClassKey($codebase, $class_storage);

        if ($class_key === null) {
            self::$outcome = self::isNamedIn($class_storage, $names) ? 'named' : 'special';
            $analyze();

            return;
        }

        $key = $context_key . ' ' . str_replace(strtolower($class_storage->name), '', strtolower($method_id))
            . ' ' . (string) $method_storage->location?->getHash()
            // the bodies that don't depend on the class have no suffix
            . (DataFlowNode::$location_suffix === '' ? '' : ' with nodes of the class')
            . ' ' . $class_key
            . ($names['escape'] === [] ? '' : self::getAncestorsKey($class_storage));

        foreach (self::$journals[$key] ?? [] as [$journal, $answers, $journal_storage]) {
            if (self::getAnswers($codebase, $class_storage, $journal) === $answers) {
                if ($journal->replayFor(
                    $source,
                    $class_storage->name,
                    $journal_storage->location->file_path ?? '',
                    self::getMovedLocations($journal_storage, $class_storage, $journal),
                )) {
                    ++self::$replay_count;
                    self::$outcome = 'REPLAYED';
                } else {
                    self::$outcome = 'replay failed';
                    $analyze();
                }

                return;
            }
        }

        $parts = [$context_key, DataFlowNode::$location_suffix === '' ? '' : 'suffix', $class_key, self::getAncestorsKey($class_storage)];
        $pid = $method_storage->location?->getHash() ?? '';
        self::$outcome = isset(self::$journals[$key]) ? 'other answers' : 'new key';
        if (!isset(self::$journals[$key]) && isset(self::$parts[$pid])) {
            foreach ($parts as $i => $part) {
                if ($part !== self::$parts[$pid][$i] && ($i !== 3 || $names['escape'] !== [])) {
                    if ($i === 2) { $a = self::$class_fields[$part] ?? []; $b = self::$class_fields[self::$parts[$pid][2]] ?? []; foreach ($a as $n => $v) { if ($v !== ($b[$n] ?? null)) { self::$outcome .= " $n"; } } }
                    if ($i === 0) { self::$outcome .= " " . preg_replace("/=.*|:.*/", "", (string) (array_values(array_diff(explode(" ", $part), explode(" ", self::$parts[$pid][0])))[0] ?? "missing")); }
                    self::$outcome .= ' ' . ['context', 'suffix', 'class', 'ancestors'][$i];
                }
            }
        }
        self::$parts[$pid] = $parts;
        if (count(self::$journals[$key] ?? []) >= self::MAX_JOURNALS) {
            self::$outcome = 'max';
            $analyze();

            return;
        }

        $journal = new TaintJournal($class_storage->name);

        $journal->observed['method'][strtolower((string) $method_storage->cased_name)] = true;

        foreach ($names['own'] as $name => $_) {
            $journal->observed['method'][strtolower($name)] = true;
            $journal->observed['property'][$name] = true;
            $journal->observed['constant'][$name] = true;
        }

        TaintJournal::$current = $journal;

        try {
            $analyze();
        } finally {
            TaintJournal::$current = null;
        }

        $journal->observeNodes();
        $answers = $journal->is_incomplete ? null : self::getAnswers($codebase, $class_storage, $journal);

        if ($answers === null && !$journal->is_incomplete) {
            self::$outcome = 'descendant';
        }
        if ($answers !== null) {
            self::$journals[$key][] = [$journal, $answers, $class_storage];
        }
    }

    /**
     * What $class_storage answers to the lookups of the journal, or null if a subclass has one of the members, which
     * the calls of the body go to
     */
    private static function getAnswers(
        Codebase $codebase,
        ClassLikeStorage $class_storage,
        TaintJournal $journal,
    ): ?string {
        $observed = $journal->observed;
        $observed['method'] += self::MAGIC_METHODS;

        foreach ($class_storage->dependent_classlikes as $descendant => $_) {
            $descendant_storage = $codebase->classlike_storage_provider->get($descendant);

            if (array_intersect_key($descendant_storage->methods, $observed['method']) !== []
                || array_intersect_key($descendant_storage->properties, $observed['property']) !== []
            ) {
                return null;
            }
        }

        $answers = '';

        foreach ($observed as $kind => $names) {
            ksort($names);

            foreach ($names as $name => $_) {
                $member = match ($kind) {
                    'method' => $class_storage->methods[$name]
                        ?? $class_storage->pseudo_methods[$name]
                        ?? $class_storage->pseudo_static_methods[$name]
                        ?? null,
                    'property' => $class_storage->properties[$name] ?? null,
                    'constant' => $class_storage->constants[$name] ?? null,
                };
                $answers .= $name . '=' . match ($kind) {
                    'method' => (string) ($class_storage->declaring_method_ids[$name] ?? '')
                        . '/' . (string) ($class_storage->appearing_method_ids[$name] ?? '')
                        // those the types of the method may come from
                        . '/' . implode(',', array_keys($class_storage->overridden_method_ids[$name] ?? [])),
                    'property' => ($class_storage->declaring_property_ids[$name] ?? '')
                        . '/' . ($class_storage->appearing_property_ids[$name] ?? '')
                        . (isset($class_storage->property_taint_sources[$name]) ? '!' : '')
                        . ($class_storage->pseudo_property_get_types['$' . $name] ?? null)?->getId()
                        . '/' . ($class_storage->pseudo_property_set_types['$' . $name] ?? null)?->getId(),
                    'constant' => '',
                } . ($member === null ? '' : self::$declarations[spl_object_id($member)] ??= self::describe($member))
                    . ' ';
            }
        }

        return str_replace([$class_storage->name, strtolower($class_storage->name)], 'static', $answers);
    }

    /**
     * Where $to has what $from, which answers the same, has for the members the journal looked up
     *
     * @return array<string, CodeLocation> by offsets in the file of $from
     */
    private static function getMovedLocations(
        ClassLikeStorage $from,
        ClassLikeStorage $to,
        TaintJournal $journal,
    ): array {
        $locations = [];

        foreach (['method' => 'methods', 'property' => 'properties', 'constant' => 'constants'] as $kind => $members) {
            foreach (array_intersect_key($from->{$members}, $journal->observed[$kind]) as $name => $member) {
                self::addMovedLocations($locations, $member, $to->{$members}[$name]);
            }
        }

        return $locations;
    }

    /**
     * @param array<string, CodeLocation> $locations
     */
    private static function addMovedLocations(array &$locations, mixed $from, mixed $to): void
    {
        if ($from instanceof CodeLocation) {
            if ($to instanceof CodeLocation) {
                $locations[$from->raw_file_start . '-' . $from->raw_file_end] = $to;
            }

            return;
        }

        if ($from instanceof Union) {
            return;
        }

        if (is_object($from) && is_object($to)) {
            $from = get_object_vars($from);
            $to = get_object_vars($to);
        }

        if (is_array($from) && is_array($to)) {
            foreach ($from as $key => $value) {
                self::addMovedLocations($locations, $value, $to[$key] ?? null);
            }
        }
    }

    /**
     * What the code using a member may see of it: not where it is written, nor what only matters to its own analysis
     */
    private static function describe(mixed $value): string
    {
        if ($value instanceof Union) {
            return $value->getId();
        }

        if ($value instanceof CodeLocation) {
            return '';
        }

        if (is_object($value)) {
            $value = array_diff_key(get_object_vars($value), self::IGNORED_DECLARATION);
        }

        if (!is_array($value)) {
            return is_string($value) ? $value : (string) json_encode($value);
        }

        $description = '';

        /** @var mixed $item */
        foreach ($value as $key => $item) {
            if ($item !== null && $item !== [] && $item !== false) {
                $description .= $key . ':' . self::describe($item) . ',';
            }
        }

        return '{' . $description . '}';
    }

    /**
     * What a body may see of the class without looking up one of its members, null if that isn't enough to know what
     * it does for the class
     */
    private static function getClassKey(Codebase $codebase, ClassLikeStorage $storage): ?string
    {
        if (array_key_exists($storage->name, self::$class_keys)) {
            return self::$class_keys[$storage->name];
        }

        self::$class_keys[$storage->name] = null;

        if (self::isSpecial($codebase, $storage)) {
            return null;
        }

        // an issue of the body is for all the classes, unless one suppresses it
        $fields = [array_values($storage->suppressed_issues)];

        if ($codebase->find_unused_code !== null) {
            // that of the Laravel plugin looks for the constructor of what the container makes
            $fields[] = isset($storage->methods['__construct']);
        }

        foreach (self::FIELDS as $field) {
            /** @var mixed */
            $fields[$field] = $storage->{$field};
        }

        try {
            $serialized = serialize($fields);
        } catch (Throwable) {
            return null;
        }

        $h = hash("xxh128", str_replace([$storage->name, strtolower($storage->name)], "static", $serialized));
        self::$class_fields[$h] = array_map(static fn(mixed $v): string => str_replace([$storage->name, strtolower($storage->name)], "static", serialize($v)), $fields);

        return self::$class_keys[$storage->name] = hash('xxh128', str_replace(
            [$storage->name, strtolower($storage->name)],
            'static',
            $serialized,
        ));
    }

    /**
     * Whether this run needs nothing else of the bodies than what the journals have
     */
    private static function isAvailable(Codebase $codebase, ClassLikeStorage $class_storage): bool
    {
        $graph = $codebase->taint_flow_graph;

        if (!self::$is_enabled
            || $graph === null
            || ($codebase->code_use_graph->record_edges && $codebase->find_unused_code === null)
            || $codebase->collect_locations
            || $codebase->store_node_types
            || $codebase->alter_code
            || $codebase->diff_methods
            || $codebase->diff_run
            || $codebase->server_mode
            || $codebase->language_server
            // a name another string can have by chance
            || !str_contains($class_storage->name, '\\')
        ) {
            return false;
        }

        if (self::$graph_id !== spl_object_id($graph)) {
            self::clearCache();
            self::$graph_id = spl_object_id($graph);
            self::$has_other_hooks = !self::arePluginsClassIndependent($codebase);

            foreach ($codebase->plugin_hooks as $hook) {
                TaintJournal::$members_of_hooks += array_fill_keys(self::CLASS_INDEPENDENT_HOOKS[$hook] ?? [], true);
            }
        }

        return !self::$has_other_hooks;
    }

    private static function canBeSummarized(
        Codebase $codebase,
        TraitAnalyzer $source,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
    ): bool {
        return $method_storage->location !== null
            && $method_storage->cased_name !== '__construct'
            && !IssueBuffer::isRecording()
            && DataFlowNode::$body_suffix === null
            && DataFlowNode::$method_suffixes === []
            && self::isAvailable($codebase, $class_storage);
    }

    /**
     * Whether the hooks give the same result for the classes that look the same
     *
     * @psalm-mutation-free
     */
    private static function arePluginsClassIndependent(Codebase $codebase): bool
    {
        return array_all(
            $codebase->plugin_hooks,
            static fn(string $hook): bool => isset(self::CLASS_INDEPENDENT_HOOKS[$hook])
                || array_diff_key(class_implements($hook) ?: [$hook => true], self::EVENTS_OUT_OF_BODIES) === [],
        );
    }

    /**
     * Whether the class isn't one with a name whose code alone tells what it is
     */
    private static function isSpecial(Codebase $codebase, ClassLikeStorage $storage): bool
    {
        $methods = $codebase->methods;
        $properties = $codebase->properties;

        return $storage->is_enum
            || $storage->is_trait
            || $storage->is_interface
            || $storage->anonymous
            || $storage->location === null
            || $methods->return_type_provider->has($storage->name)
            || $methods->capabilities_provider->has($storage->name)
            || $methods->params_provider->has($storage->name)
            || $methods->existence_provider->has($storage->name)
            || $methods->visibility_provider->has($storage->name)
            || $properties->property_existence_provider->has($storage->name)
            || $properties->property_type_provider->has($storage->name)
            || $properties->property_visibility_provider->has($storage->name);
    }

    /**
     * What the code the object is given to may see of it
     *
     * @psalm-mutation-free
     */
    private static function getAncestorsKey(ClassLikeStorage $storage): string
    {
        return ' ' . hash(
            'xxh128',
            implode(' ', [...$storage->parent_classes, '', ...$storage->class_implements, '', ...$storage->used_traits]),
        );
    }

    /**
     * What the context of the methods of the class says of something else than the properties, null if it says
     * something no class of a file without other code should have
     *
     * @psalm-mutation-free
     */
    private static function getContextKey(Context $context, ClassLikeStorage $class_storage, array $names): ?string
    {
        $values = '';

        /** @var mixed $value */
        foreach (get_object_vars($context) as $name => $value) {
            if (isset(self::IGNORED_CONTEXT[$name]) || $value === null || $value === [] || $value === false) {
                continue;
            }

            if (!is_scalar($value)) {
                return null;
            }

            $values .= $name . '=' . $value . ' ';
        }

        foreach ($names['property'] as $name => $_) {
            $type = $context->vars_in_scope['$this->' . $name] ?? null;

            if ($type !== null) {
                $values .= '$' . $name . ':' . str_replace($class_storage->name, 'static', $type->getId())
                    . ' ';
            }
        }

        return $values;
    }

    /**
     * Whether the code that has the names may name the class
     *
     * @param Names $names
     * @psalm-mutation-free
     */
    private static function isNamedIn(ClassLikeStorage $storage, array $names): bool
    {
        $name_lc = strtolower($storage->name);

        return isset($names['import'][$name_lc])
            || isset($names['class'][substr($name_lc, (int) strrpos($name_lc, '\\') + 1)]);
    }

    /**
     * @return Names|null
     */
    private static function getNamesOf(Codebase $codebase, MethodStorage $storage): ?array
    {
        $location = $storage->stmt_location ?? $storage->location;
        $types = self::getTypes($storage);

        if ($location === null) {
            return $storage->builtin ? self::getNames('', $types) : null;
        }

        $id = $location->file_path . ':' . $location->raw_file_start;

        if (!array_key_exists($id, self::$names_of_methods)) {
            $aliases = $storage->defining_fqcln !== null
                && $codebase->classlike_storage_provider->has($storage->defining_fqcln)
                ? $codebase->classlike_storage_provider->get($storage->defining_fqcln)->aliases
                : null;

            if ($aliases === null) {
                return self::$names_of_methods[$id] = null;
            }

            $names = self::getNames(
                substr(
                    $codebase->file_provider->getContents($location->file_path),
                    $location->raw_file_start,
                    $location->raw_file_end - $location->raw_file_start + 1,
                ),
                $types,
            );

            if ($names !== null) {
                foreach ($aliases->uses as $class) {
                    $names['import'][strtolower($class)] = true;
                }

                foreach ($storage->params as $param) {
                    if ($param->promoted_property) {
                        $names['property'][$param->name] = true;
                    }
                }
            }

            self::$names_of_methods[$id] = $names;
        }

        return self::$names_of_methods[$id];
    }

    /**
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    private static function getTypes(FunctionLikeStorage $storage): string
    {
        $types = ($storage->return_type?->getId() ?? '') . ' ' . ($storage->signature_return_type?->getId() ?? '');

        foreach ($storage->params as $param) {
            $types .= ' ' . ($param->type?->getId() ?? '') . ' ' . ($param->out_type?->getId() ?? '');
        }

        return $types;
    }

    /**
     * The members $code and $types name, on any class, or null if the code may name one another way
     *
     * @return Names|null
     * @psalm-pure
     */
    private static function getNames(string $code, string $types): ?array
    {
        $names = ['method' => [], 'property' => [], 'constant' => [], 'class' => [], 'import' => [], 'own' => [], 'escape' => []];
        $documents = [$types];
        $tokens = [];

        foreach (PhpToken::tokenize('<?php ' . $code) as $token) {
            if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                $documents[] = $token->text;
            } elseif (!$token->is(T_WHITESPACE)) {
                $tokens[] = $token;
            }
        }

        $creates_unnamed_class = false;
        $names_dynamically = false;
        $names_its_class = false;

        foreach ($tokens as $i => $token) {
            $next = $tokens[$i + 1] ?? null;
            $after_next = $tokens[$i + 2] ?? null;

            if ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
                && $next !== null
                && in_array(
                    strtolower(($tokens[$i - 1] ?? null)?->text ?? ''),
                    // what a call returns may be the object
                    ['$this', 'static', 'self', 'parent', ')'],
                    true,
                )
            ) {
                $names['own'][ltrim($next->text, '$')] = true;
            }

            // the object itself, or its class, rather than one of its members
            if (($token->text === '$this'
                    && !$next?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])
                    && !($next?->is(';') && ($tokens[$i - 1] ?? null)?->is(T_RETURN)))
                || ($token->is(T_STATIC) && ($tokens[$i - 1] ?? null)?->is(T_NEW))
                || ($token->is(T_DOUBLE_COLON) && $next?->is(T_CLASS))
            ) {
                $names['escape']['$this'] = true;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])
                && !($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
                && (!$next?->is('(') || ($tokens[$i - 1] ?? null)?->is(T_NEW))
            ) {
                self::addClasses($names, $token->text);
            }

            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                && str_contains($token->text, '\\')
            ) {
                self::addClasses($names, $token->text);
            }

            if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
                if (preg_match('/^(?:.*::)?\$?(\w+)$/sD', trim($token->text, '\'"'), $matches) === 1) {
                    self::addToAll($names, $matches[1]);
                }
            } elseif ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                if ($next?->is('{') && $after_next?->is(T_CONSTANT_ENCAPSED_STRING) && $tokens[$i + 3]->is('}')) {
                    continue;
                }

                if ($next === null || $next->is(['{', '$', T_VARIABLE])) {
                    if (isset($names['own'][ltrim($next?->text ?? '', '$')])) {
                        return null;
                    }

                    $names_dynamically = true;
                } elseif ($after_next?->is('(')) {
                    $names['method'][strtolower($next->text)] = true;
                } else {
                    $names['property'][$next->text] = true;
                }
            } elseif ($token->is(T_DOUBLE_COLON)) {
                if ($next === null || $next->is(['{', '$']) || ($next->is(T_VARIABLE) && $after_next?->is('('))) {
                    if (isset($names['own'][ltrim($next?->text ?? '', '$')])) {
                        return null;
                    }

                    $names_dynamically = true;
                } elseif ($next->is(T_VARIABLE)) {
                    $names['property'][substr($next->text, 1)] = true;
                } elseif ($after_next?->is('(')) {
                    $names['method'][strtolower($next->text)] = true;
                } elseif ($next->is(T_CLASS)) {
                    $names_its_class = true;
                } else {
                    $names['constant'][$next->text] = true;
                }
            } elseif ($token->is(T_NEW)) {
                if ($next !== null && in_array(strtolower($next->text), ['static', 'self', 'parent'], true)) {
                    $names['method']['__construct'] = true;
                } elseif ($next?->is([T_VARIABLE, '('])) {
                    $creates_unnamed_class = true;
                }
            } elseif ($token->is(T_STRING)) {
                if (in_array(strtolower($token->text), ['get_class', 'get_called_class'], true)) {
                    $names['escape']['$this'] = true;
                    $names_its_class = true;
                }
            } elseif ($token->is(',')) {
                // `[$this, $method]`
                if ($i >= 2
                    && $tokens[$i - 2]->is('[')
                    && $tokens[$i - 1]->text === '$this'
                    && !$next?->is(T_CONSTANT_ENCAPSED_STRING)
                ) {
                    return null;
                }
            } elseif (($token->is([T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_GLOBAL, T_CLASS])
                    || $token->text === '$GLOBALS')
                && ($tokens[$i - 1] ?? null)?->is(T_DOUBLE_COLON) !== true
            ) {
                return null;
            }
        }

        if ($creates_unnamed_class && $names_its_class) {
            $names['method']['__construct'] = true;
        }

        // on an object that may be this one
        if ($names_dynamically && $names['escape'] !== []) {
            return null;
        }

        foreach ($documents as $document) {
            // the types are in its tags
            self::addClasses($names, $document === $types ? $types : (string) strstr($document, '@'));
            preg_match_all('/(?:->|::)\s*\$?(\w+)/', $document, $matches);

            foreach ($matches[1] as $name) {
                self::addToAll($names, $name);
            }
        }

        return $names;
    }

    /**
     * Adds the last part of the names of $code
     *
     * @param Names $names
     * @psalm-external-mutation-free
     */
    private static function addClasses(array &$names, string $code): void
    {
        preg_match_all('/[\w\x80-\xff]+(?!\\\\*[\w\x80-\xff])/', strtolower($code), $matches);
        $names['class'] += array_fill_keys($matches[0], true);
    }

    /**
     * @param Names $names
     * @psalm-external-mutation-free
     */
    private static function addToAll(array &$names, string $name): void
    {
        $names['method'][strtolower($name)] = true;
        $names['property'][$name] = true;
        $names['constant'][$name] = true;
    }

    /**
     * @psalm-capabilities write-globals
     */
    public static function clearCache(): void
    {
        self::$graph_id = null;
        self::$journals = [];
        self::$class_keys = [];
        self::$declarations = [];
        TaintJournal::$members_of_hooks = [];
        self::$names_of_methods = [];
    }
}

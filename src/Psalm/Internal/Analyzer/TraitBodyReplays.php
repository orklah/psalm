<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Closure;
use PhpToken;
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

use function array_all;
use function array_any;
use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_exists;
use function class_implements;
use function get_object_vars;
use function hash;
use function in_array;
use function is_scalar;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function serialize;
use function spl_object_id;
use function str_contains;
use function str_replace;
use function str_starts_with;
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
 * The bodies of the traits of a library are analyzed again for each class using them only for the taints of its
 * objects: no issue is reported in them. When two classes differ in nothing the body can see, that analysis does the
 * same for both, on nodes of their own: this gives the second one its nodes without analyzing the body again.
 *
 * The body sees of its class: what it inherits, the traits it uses, and the members of its own that the body, or a
 * method it calls on the class, names. Two classes with none of the latter and the same of the others are alike.
 * What is done for them is only copied after the analysis of the body for two classes gave the same.
 *
 * @internal
 * @psalm-type Names = array{method: array<string, true>, property: array<string, true>, constant: array<string, true>, class: array<string, true>, import: array<string, true>, own: array<string, true>, escape: array<string, true>}
 */
final class TraitBodyReplays
{
    /**
     * The start of the names of the hooks whose result only depends on the class of an expression through its type and
     * members
     */
    private const CLASS_INDEPENDENT_HOOKS = [
        'Psalm\\Internal\\Provider\\AddRemoveTaints\\',
        'Psalm\\LaravelPlugin\\',
        'Psalm\\Plugin\\Shepherd',
    ];

    /** Other such hooks, with the methods and properties whose use they make depend on the class or on earlier code */
    private const HOOKS_ON_MEMBERS = [
        'Psalm\\SymfonyPsalmPlugin\\Handler\\AiTemplateVariablesHandler' => [],
        'Psalm\\SymfonyPsalmPlugin\\Handler\\ConsoleHandler' => ['addargument', 'addoption', 'getargument', 'getoption'],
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

    /** Tests turn it off to compare */
    public static bool $is_enabled = true;

    private static ?int $graph_id = null;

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
            $analyze();

            return;
        }

        InheritedBodySummaries::run(
            $codebase,
            $names,
            $context_key . ' ' . str_replace(strtolower($class_storage->name), '', strtolower($method_id))
                . ' ' . (string) $method_storage->location?->getHash()
                // the bodies that don't depend on the class have no suffix
                . (DataFlowNode::$location_suffix === '' ? '' : ' with nodes of the class')
                . self::getSymbolsOfFile($codebase, $class_storage),
            $class_storage,
            null,
            $analyze,
        );
    }

    /**
     * Whether this run needs nothing else of the bodies than what the journals have
     */
    public static function isAvailable(Codebase $codebase, ClassLikeStorage $class_storage): bool
    {
        $graph = $codebase->taint_flow_graph;

        if (!self::$is_enabled
            || $graph === null
            || $codebase->code_use_graph->record_edges
            || $codebase->collect_locations
            || $codebase->store_node_types
            || $codebase->alter_code
            || $codebase->diff_methods
            || $codebase->diff_run
            || $codebase->server_mode
            || $codebase->language_server
            // a name another string can have by chance
            || !str_contains($class_storage->name, '\\')
            || !self::arePluginsClassIndependent($codebase)
        ) {
            return false;
        }

        if (self::$graph_id !== spl_object_id($graph)) {
            self::clearCache();
            self::$graph_id = spl_object_id($graph);

            foreach ($codebase->plugin_hooks as $hook) {
                TaintJournal::$members_of_hooks += array_fill_keys(self::HOOKS_ON_MEMBERS[$hook] ?? [], true);
            }
        }

        return true;
    }

    private static function canBeSummarized(
        Codebase $codebase,
        TraitAnalyzer $source,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
    ): bool {
        return $method_storage->location !== null
            && $method_storage->cased_name !== '__construct'
            && !$codebase->config->isInProjectDirs($method_storage->location->file_path)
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
            static fn(string $hook): bool => isset(self::HOOKS_ON_MEMBERS[$hook])
                || array_any(
                    self::CLASS_INDEPENDENT_HOOKS,
                    static fn(string $start): bool => str_starts_with($hook, $start),
                )
                || array_diff_key(class_implements($hook) ?: [$hook => true], self::EVENTS_OUT_OF_BODIES) === [],
        );
    }

    /**
     * Whether the class isn't one with a name whose code alone tells what it is
     */
    public static function isSpecial(Codebase $codebase, ClassLikeStorage $storage): bool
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
     * The functions and constants the file of the class makes known to it
     */
    private static function getSymbolsOfFile(Codebase $codebase, ClassLikeStorage $storage): string
    {
        $file_storage = $storage->location === null
            ? null
            : $codebase->file_storage_provider->get($storage->location->file_path);

        return $file_storage === null
            || ($file_storage->declaring_function_ids === [] && $file_storage->declaring_constants === [])
            ? ''
            : ' ' . hash('xxh128', serialize([$file_storage->declaring_function_ids, $file_storage->declaring_constants]));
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
                    . ($type->from_docblock ? '?' : '') . ($type->initialized ? '!' : '') . ' ';
            }
        }

        return $values;
    }

    /**
     * Whether the class itself has one of the members
     *
     * @param Names $names
     * @psalm-mutation-free
     */
    public static function hasOneOf(ClassLikeStorage $storage, array $names): bool
    {
        if (array_intersect_key($storage->methods, $names['method']) !== []
            || array_intersect_key($storage->pseudo_methods, $names['method']) !== []
            || array_intersect_key($storage->pseudo_static_methods, $names['method']) !== []
            || array_intersect_key($storage->properties, $names['property']) !== []
        ) {
            return true;
        }

        foreach ($names['property'] as $name => $_) {
            if (isset($storage->pseudo_property_get_types['$' . $name])
                || isset($storage->pseudo_property_set_types['$' . $name])
            ) {
                return true;
            }
        }

        foreach (array_intersect_key($storage->constants, $names['constant']) as $constant) {
            if ($constant->location === null || $constant->location->file_path === $storage->location?->file_path) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the code that has the names may name the class
     *
     * @param Names $names
     * @psalm-mutation-free
     */
    public static function isNamedIn(ClassLikeStorage $storage, array $names): bool
    {
        $name_lc = strtolower($storage->name);

        return isset($names['import'][$name_lc])
            || isset($names['class'][substr($name_lc, (int) strrpos($name_lc, '\\') + 1)]);
    }

    /**
     * @return Names|null
     */
    public static function getNamesOf(Codebase $codebase, MethodStorage $storage): ?array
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
        InheritedBodySummaries::clearCache();
        TaintJournal::$members_of_hooks = [];
        self::$names_of_methods = [];
    }
}

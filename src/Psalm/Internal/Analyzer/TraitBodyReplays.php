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
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeStorage;
use Psalm\Storage\MethodStorage;
use ReflectionClass;
use Throwable;

use function array_all;
use function array_any;
use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_exists;
use function get_object_vars;
use function hash;
use function in_array;
use function is_scalar;
use function preg_match;
use function preg_match_all;
use function serialize;
use function spl_object_id;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strrpos;
use function strtolower;
use function substr;
use function trim;

use const T_CLASS;
use const T_COMMENT;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOC_COMMENT;
use const T_DOUBLE_COLON;
use const T_EVAL;
use const T_GLOBAL;
use const T_INCLUDE;
use const T_INCLUDE_ONCE;
use const T_NEW;
use const T_NULLSAFE_OBJECT_OPERATOR;
use const T_OBJECT_OPERATOR;
use const T_REQUIRE;
use const T_REQUIRE_ONCE;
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
 * @psalm-type Names = array{method: array<string, true>, property: array<string, true>, constant: array<string, true>, file: array<string, true>}
 */
final class TraitBodyReplays
{
    /** The classes a body is analyzed for, at most, to find two for which it does the same */
    private const MAX_ANALYSES = 4;

    /** The methods a body calls, directly or not, at most, to look for the members it sees in them */
    private const MAX_CALLED_METHODS = 300;

    /**
     * The start of the names of the hooks whose result only depends on the class of an expression through its type and
     * members
     */
    private const CLASS_INDEPENDENT_HOOKS = [
        'Psalm\\Internal\\Provider\\AddRemoveTaints\\',
        'Psalm\\LaravelPlugin\\',
        'Psalm\\Plugin\\Shepherd',
    ];

    /**
     * What isn't compared between two classes: where they are, and what follows from the rest
     */
    private const IGNORED_FIELDS = [
        'name' => true,
        'location' => true,
        'stmt_location' => true,
        'namespace_name_location' => true,
        'aliases' => true,
        'description' => true,
        // the members, compared by name
        'constants' => true,
        'string_starts' => true,
        'methods' => true,
        'pseudo_methods' => true,
        'pseudo_static_methods' => true,
        'pseudo_method_overloads' => true,
        'pseudo_static_method_overloads' => true,
        'declaring_pseudo_method_ids' => true,
        'declaring_pseudo_static_method_ids' => true,
        'declaring_method_ids' => true,
        'appearing_method_ids' => true,
        'overridden_method_ids' => true,
        'documenting_method_ids' => true,
        'inheriting_trait_methods' => true,
        'inheritable_method_ids' => true,
        'inherited_method_sources' => true,
        'properties' => true,
        'pseudo_property_set_types' => true,
        'pseudo_property_get_types' => true,
        'declared_pseudo_property_set_names' => true,
        'declared_pseudo_property_get_names' => true,
        'property_taint_sources' => true,
        'declaring_property_ids' => true,
        'appearing_property_ids' => true,
        'inheritable_property_ids' => true,
        'overridden_property_ids' => true,
        'initialized_properties' => true,
    ];

    /** What the context of the methods of a class has that is that class's, or is compared apart */
    private const IGNORED_CONTEXT = [
        'self' => true,
        'include_location' => true,
        'vars_in_scope' => true,
        'vars_possibly_in_scope' => true,
        // the types of closures analyzed, by closure
        'analysed_closures' => true,
        'constants' => true,
    ];

    /** The methods PHP calls without the body naming them */
    private const IMPLICIT_METHODS = [
        '__get' => true,
        '__set' => true,
        '__isset' => true,
        '__unset' => true,
        '__call' => true,
        '__callstatic' => true,
        '__tostring' => true,
        '__invoke' => true,
        '__clone' => true,
        '__destruct' => true,
        '__sleep' => true,
        '__wakeup' => true,
        '__serialize' => true,
        '__unserialize' => true,
        '__set_state' => true,
        '__debuginfo' => true,
        'serialize' => true,
        'unserialize' => true,
        'jsonserialize' => true,
        'count' => true,
        'getiterator' => true,
        'current' => true,
        'key' => true,
        'next' => true,
        'rewind' => true,
        'valid' => true,
        'offsetget' => true,
        'offsetset' => true,
        'offsetexists' => true,
        'offsetunset' => true,
    ];

    /** Tests turn it off to compare */
    public static bool $is_enabled = true;

    /** How many bodies weren't analyzed again */
    public static int $replay_count = 0;

    private static ?int $graph_id = null;

    /**
     * What the analyses of the bodies did, by body and what they see of the class: the journal of the last one, how
     * many there were, and whether the last two did the same
     *
     * @var array<string, array{TaintJournal, int, bool}>
     */
    private static array $journals = [];

    /** @var array<string, string|null> what getClassKey() returns */
    private static array $class_keys = [];

    /** @var array<string, Names|null> */
    private static array $names_of_bodies = [];

    /** @var array<string, Names|null> */
    private static array $names_of_methods = [];

    /** @var array<string, array<array-key, true>> lowercase */
    private static array $words_of_files = [];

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
        $codebase = $source->getCodebase();
        $key = TaintJournal::$current === null
            ? self::getKey($codebase, $source, $method_storage, $class_storage, $method_id, $context)
            : null;

        if ($key === null) {
            $analyze();

            return;
        }

        [$known, $count, $is_confirmed] = self::$journals[$key] ?? [null, 0, false];

        if ($known !== null && $is_confirmed) {
            if ($known->replayFor($class_storage->name)) {
                ++self::$replay_count;
            } else {
                $analyze();
            }

            return;
        }

        if ($count >= self::MAX_ANALYSES) {
            $analyze();

            return;
        }

        $journal = new TaintJournal($class_storage->name);
        TaintJournal::$current = $journal;

        try {
            $analyze();
        } finally {
            TaintJournal::$current = null;
        }

        if ($journal->is_incomplete) {
            self::$journals[$key] = [$journal, self::MAX_ANALYSES, false];

            return;
        }

        self::$journals[$key] = [$journal, $count + 1, $known !== null && $journal->isSameAs($known)];
    }

    private static function getKey(
        Codebase $codebase,
        TraitAnalyzer $source,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
        string $method_id,
        Context $context,
    ): ?string {
        $graph = $codebase->taint_flow_graph;
        $location = $method_storage->location;

        if (!self::$is_enabled
            || $graph === null
            || $location === null
            || $method_storage->cased_name === '__construct'
            || $codebase->config->isInProjectDirs($location->file_path)
            || $codebase->config->mayReportIssuesOfFile($location->file_path)
            || $codebase->code_use_graph->record_edges
            || $codebase->collect_locations
            || $codebase->store_node_types
            || $codebase->alter_code
            || $codebase->diff_methods
            || $codebase->diff_run
            || $codebase->server_mode
            || $codebase->language_server
            || IssueBuffer::isRecording()
            || DataFlowNode::$body_suffix !== null
            || DataFlowNode::$method_suffixes !== []
            || $source->getSuppressedIssues() !== []
            // a name another string can have by chance
            || !str_contains($class_storage->name, '\\')
            || !self::arePluginsClassIndependent($codebase)
        ) {
            return null;
        }

        if (self::$graph_id !== spl_object_id($graph)) {
            self::clearCache();
            self::$graph_id = spl_object_id($graph);
        }

        $class_key = self::getClassKey($codebase, $class_storage);
        $context_key = self::getContextKey($context);

        if ($class_key === null || $context_key === null) {
            return null;
        }

        $key = $class_key . ' ' . $context_key . ' ' . str_replace(
            strtolower($class_storage->name),
            '',
            strtolower($method_id),
        ) . ' ' . $location->file_path . ':' . $location->raw_file_start
            // the bodies that don't depend on the class have no suffix
            . (DataFlowNode::$location_suffix === '' ? '' : ' with nodes of the class');

        if (!array_key_exists($key, self::$names_of_bodies)) {
            self::$names_of_bodies[$key] = self::getNamesSeen($codebase, $method_storage, $class_storage);
        }

        $names = self::$names_of_bodies[$key];

        if ($names === null
            || self::hasOneOf($class_storage, $names)
            || self::isNamedIn($codebase, $class_storage, $names['file'])
        ) {
            return null;
        }

        foreach ($names['property'] as $name => $_) {
            $type = $context->vars_in_scope['$this->' . $name] ?? null;

            if ($type !== null) {
                $key .= ' $' . $name . ':' . str_replace($class_storage->name, 'static', $type->getId())
                    . ($type->from_docblock ? '?' : '') . ($type->initialized ? '!' : '');
            }
        }

        return $key;
    }

    /**
     * @psalm-mutation-free
     */
    private static function arePluginsClassIndependent(Codebase $codebase): bool
    {
        return array_all(
            $codebase->plugin_hooks,
            static fn(string $hook): bool => array_any(
                self::CLASS_INDEPENDENT_HOOKS,
                static fn(string $start): bool => str_starts_with($hook, $start),
            ),
        );
    }

    /**
     * All there is to know of a class but its own members, the same for the classes that only differ by those: null if
     * its bodies are always analyzed
     */
    private static function getClassKey(Codebase $codebase, ClassLikeStorage $storage): ?string
    {
        if (array_key_exists($storage->name, self::$class_keys)) {
            return self::$class_keys[$storage->name];
        }

        self::$class_keys[$storage->name] = null;
        $methods = $codebase->methods;
        $properties = $codebase->properties;

        if ($storage->is_enum
            || $storage->is_trait
            || $storage->is_interface
            || $storage->anonymous
            || $storage->has_children
            || $storage->location === null
            || $storage->suppressed_issues !== []
            || $methods->return_type_provider->has($storage->name)
            || $methods->capabilities_provider->has($storage->name)
            || $methods->params_provider->has($storage->name)
            || $methods->existence_provider->has($storage->name)
            || $methods->visibility_provider->has($storage->name)
            || $properties->property_existence_provider->has($storage->name)
            || $properties->property_type_provider->has($storage->name)
            || $properties->property_visibility_provider->has($storage->name)
        ) {
            return null;
        }

        // the functions and constants the file of the class makes known to it
        $file_storage = $codebase->file_storage_provider->get($storage->location->file_path);

        if ($file_storage->functions !== []
            || $file_storage->constants !== []
            || $file_storage->required_file_paths !== []
            || $file_storage->required_by_file_paths !== []
        ) {
            return null;
        }

        $fields = [];

        foreach ((new ReflectionClass(ClassLikeStorage::class))->getProperties() as $property) {
            if (!$property->isStatic() && !isset(self::IGNORED_FIELDS[$property->getName()])) {
                /** @var mixed */
                $fields[$property->getName()] = $property->getValue($storage);
            }
        }

        try {
            $serialized = serialize($fields);
        } catch (Throwable) {
            return null;
        }

        return self::$class_keys[$storage->name] = hash('xxh128', str_replace(
            [$storage->name, strtolower($storage->name)],
            'static',
            $serialized,
        ));
    }

    /**
     * What the context of the methods of the class says of something else than the properties, null if it says
     * something no class of a file without other code should have
     *
     * @psalm-mutation-free
     */
    private static function getContextKey(Context $context): ?string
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

        return $values;
    }

    /**
     * Whether the class itself has one of the members
     *
     * @param Names $names
     * @psalm-mutation-free
     */
    private static function hasOneOf(ClassLikeStorage $storage, array $names): bool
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
     * Whether one of the files may name the class
     *
     * @param array<string, true> $files
     */
    private static function isNamedIn(Codebase $codebase, ClassLikeStorage $storage, array $files): bool
    {
        $short_name = strtolower(substr($storage->name, (int) strrpos($storage->name, '\\') + 1));

        foreach ($files as $file_path => $_) {
            if (!isset(self::$words_of_files[$file_path])) {
                preg_match_all(
                    '/[\w\x80-\xff]+/',
                    strtolower($codebase->file_provider->getContents($file_path)),
                    $matches,
                );
                self::$words_of_files[$file_path] = array_fill_keys($matches[0], true);
            }

            if (isset(self::$words_of_files[$file_path][$short_name])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The members the body may see, in its code and in the methods it may call that aren't of the class itself, or
     * null if it may see others
     *
     * @return Names|null
     */
    private static function getNamesSeen(
        Codebase $codebase,
        MethodStorage $method_storage,
        ClassLikeStorage $class_storage,
    ): ?array {
        $names = self::getNamesOf($codebase, $method_storage, false);

        if ($names === null) {
            return null;
        }

        $names['method'] += self::IMPLICIT_METHODS;
        $pending = $names['method'];
        $count = 0;

        while ($pending !== []) {
            $new_methods = [];

            foreach ($pending as $name => $_) {
                $method_id = $class_storage->declaring_method_ids[$name] ?? null;

                if ($method_id === null || isset($class_storage->methods[$name])) {
                    continue;
                }

                if (++$count > self::MAX_CALLED_METHODS) {
                    return null;
                }

                $names_of_method = self::getNamesOf($codebase, $codebase->methods->getStorage($method_id), true);

                if ($names_of_method === null) {
                    return null;
                }

                $new_methods += array_diff_key($names_of_method['method'], $names['method']);
                $names['method'] += $names_of_method['method'];
                $names['property'] += $names_of_method['property'];
                $names['constant'] += $names_of_method['constant'];
                $names['file'] += $names_of_method['file'];
            }

            $pending = $new_methods;
        }

        return $names;
    }

    /**
     * @return Names|null
     */
    private static function getNamesOf(Codebase $codebase, MethodStorage $storage, bool $is_called): ?array
    {
        $location = $storage->stmt_location ?? $storage->location;
        $types = self::getTypes($storage);

        if ($location === null) {
            return $storage->builtin ? self::getNames('', $types, $is_called) : null;
        }

        $id = $location->file_path . ':' . $location->raw_file_start . ($is_called ? ' called' : '');

        if (!array_key_exists($id, self::$names_of_methods)) {
            self::$names_of_methods[$id] = self::getNames(
                substr(
                    $codebase->file_provider->getContents($location->file_path),
                    $location->raw_file_start,
                    $location->raw_file_end - $location->raw_file_start + 1,
                ),
                $types,
                $is_called,
            );
        }

        $names = self::$names_of_methods[$id];

        if ($names !== null) {
            $names['file'][$location->file_path] = true;
        }

        return $names;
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
    private static function getNames(string $code, string $types, bool $is_called): ?array
    {
        $names = ['method' => [], 'property' => [], 'constant' => [], 'file' => []];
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
        $names_its_class = false;

        foreach ($tokens as $i => $token) {
            $next = $tokens[$i + 1] ?? null;
            $after_next = $tokens[$i + 2] ?? null;

            if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
                if (preg_match('/^(?:.*::)?\$?(\w+)$/sD', trim($token->text, '\'"'), $matches) === 1) {
                    self::addToAll($names, $matches[1]);
                }
            } elseif ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                if ($next?->is('{') && $after_next?->is(T_CONSTANT_ENCAPSED_STRING) && $tokens[$i + 3]->is('}')) {
                    continue;
                }

                if ($next === null || $next->is(['{', '$', T_VARIABLE])) {
                    if (!$is_called) {
                        return null;
                    }
                } elseif ($after_next?->is('(')) {
                    $names['method'][strtolower($next->text)] = true;
                } else {
                    $names['property'][$next->text] = true;
                }
            } elseif ($token->is(T_DOUBLE_COLON)) {
                if ($next === null || $next->is(['{', '$']) || ($next->is(T_VARIABLE) && $after_next?->is('('))) {
                    if (!$is_called) {
                        return null;
                    }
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
                    $names_its_class = true;
                }
            } elseif ($token->is(',')) {
                // `[$this, $method]`
                if (!$is_called
                    && $i >= 2
                    && $tokens[$i - 2]->is('[')
                    && $tokens[$i - 1]->text === '$this'
                    && !$next?->is(T_CONSTANT_ENCAPSED_STRING)
                ) {
                    return null;
                }
            } elseif (!$is_called
                && ($token->is([T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_GLOBAL, T_CLASS])
                    || $token->text === '$GLOBALS')
                && ($tokens[$i - 1] ?? null)?->is(T_DOUBLE_COLON) !== true
            ) {
                return null;
            }
        }

        if ($creates_unnamed_class && $names_its_class) {
            $names['method']['__construct'] = true;
        }

        foreach ($documents as $document) {
            preg_match_all('/(?:->|::)\s*\$?(\w+)/', $document, $matches);

            foreach ($matches[1] as $name) {
                self::addToAll($names, $name);
            }
        }

        return $names;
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
        self::$names_of_bodies = [];
        self::$names_of_methods = [];
        self::$words_of_files = [];
    }
}

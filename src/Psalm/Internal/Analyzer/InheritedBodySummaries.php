<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer;

use Closure;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\Statements\Expression\Assignment\InstancePropertyAssignmentAnalyzer;
use Psalm\Internal\Codebase\TaintJournal;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\MethodIdentifier;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Storage\ClassLikeStorage;
use Throwable;

use function array_diff_key;
use function array_fill_keys;
use function array_intersect_key;
use function array_key_exists;
use function array_keys;
use function count;
use function explode;
use function hash;
use function implode;
use function ksort;
use function serialize;
use function str_replace;
use function strrpos;
use function strtolower;
use function substr;

/**
 * An inherited method has a body for each class inheriting it (see InheritedMethodTaints). This analyzes it for one
 * class, notes what it adds to the taint graph and what it looks up in the class through `$this`, and gives the same
 * to the other classes for which those lookups have the same answer, whatever else they are
 *
 * @psalm-import-type Names from TraitBodyReplays
 * @internal
 */
final class InheritedBodySummaries
{
    /** The different answers of classes a body is analyzed for, at most: then it is for each class */
    private const MAX_SUMMARIES = 12;

    /** What a body may see of a class without naming it */
    private const FIELDS = [
        'has_children',
        'abstract',
        'final',
        'final_from_docblock',
        'readonly',
        'stubbed',
        'sealed_properties',
        'sealed_methods',
        'override_property_visibility',
        'override_method_visibility',
        'capabilities',
        'capabilities_type',
        'has_mutations_annotation',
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
        'yield',
        'invalid_dependencies',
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

    /** @var array<string, array<lowercase-string, ClassLikeStorage>> */
    private static array $descendants = [];

    /** For tests */
    public static int $replay_count = 0;

    /**
     * By body and what it may see without looking it up: the journals, the answers to their lookups, and whether they
     * can be used
     *
     * @var array<string, list<array{TaintJournal, string, bool}>>
     */
    private static array $summaries = [];

    /** @var array<string, ?string> by class */
    private static array $class_keys = [];

    /** @var array<string, true>|null the classes another file than their own names, lowercase */
    private static ?array $named_classes = null;

    /**
     * Runs the analysis of the inherited method $method_id for $class_storage, or does what it would
     *
     * @param Closure(): void $analyze
     */
    public static function analyze(
        StatementsAnalyzer $statements_analyzer,
        MethodIdentifier $method_id,
        ClassLikeStorage $class_storage,
        Closure $analyze,
    ): void {
        $outer_journal = TaintJournal::$current;
        TaintJournal::$current = null;

        try {
            self::analyzeInherited($statements_analyzer, $method_id, $class_storage, $analyze);
        } finally {
            TaintJournal::$current = $outer_journal;
        }
    }

    /**
     * @param Closure(): void $analyze
     */
    private static function analyzeInherited(
        StatementsAnalyzer $statements_analyzer,
        MethodIdentifier $method_id,
        ClassLikeStorage $class_storage,
        Closure $analyze,
    ): void {
        $codebase = $statements_analyzer->codebase;
        $names = TraitBodyReplays::isAvailable($codebase, $class_storage)
            ? TraitBodyReplays::getNamesOf($codebase, $codebase->methods->getStorage($method_id))
            : null;

        if ($names === null) {
            $analyze();

            return;
        }

        $key = (string) $method_id;

        foreach (DataFlowNode::$method_suffixes as $method => $suffix) {
            if (isset($names['method'][explode('::', $method)[1] ?? ''])) {
                $key .= ' ' . $method . ($suffix === ' for ' . $class_storage->name ? '' : $suffix);
            }
        }

        self::run($codebase, $names, $key, $class_storage, $statements_analyzer, $analyze);
    }

    /**
     * Analyzes the body $key is of for $class_storage, or does what it would
     *
     * @param Names $names what is in the code of the body
     * @param ?StatementsAnalyzer $statements_analyzer the code calling the method, for an inherited one
     * @param Closure(): void $analyze
     */
    public static function run(
        Codebase $codebase,
        array $names,
        string $key,
        ClassLikeStorage $class_storage,
        ?StatementsAnalyzer $statements_analyzer,
        Closure $analyze,
    ): void {
        $class_key = TraitBodyReplays::isNamedIn($class_storage, $names)
            ? null
            : self::getClassKey($codebase, $class_storage);

        if ($class_key === null) {
            $analyze();

            return;
        }

        $key .= ' ' . $class_key . ' ' . self::getAncestorsSeen($class_storage, $names);
        $same_answers = null;

        foreach (self::$summaries[$key] ?? [] as $i => [$journal, $answers, $is_usable]) {
            if (self::getAnswers($codebase, $class_storage, $journal) !== $answers) {
                continue;
            }

            if ($is_usable) {
                if ($journal->replayFor($class_storage->name, $statements_analyzer)) {
                    ++self::$replay_count;
                } else {
                    $analyze();
                }

                return;
            }

            $same_answers = $i;
            break;
        }

        $own = ['method' => [], 'property' => [], 'constant' => []] + $names;

        foreach ($names['own'] as $name => $_) {
            $own['method'][strtolower($name)] = true;
            $own['property'][$name] = true;
            $own['constant'][$name] = true;
        }

        if (count(self::$summaries[$key] ?? []) >= self::MAX_SUMMARIES
            || self::isOneWritten($codebase, $class_storage, $own)
        ) {
            $analyze();

            return;
        }

        $journal = new TaintJournal($class_storage->name, $statements_analyzer !== null);

        $journal->observed['method'] = $own['method'];
        $journal->observed['property'] = $own['property'];
        $journal->observed['constant'] = $own['constant'];

        TaintJournal::$current = $journal;

        try {
            $analyze();
        } finally {
            TaintJournal::$current = null;
        }

        $journal->observeNodes();
        $answers = $journal->is_incomplete ? null : self::getAnswers($codebase, $class_storage, $journal);

        if ($answers === null) {
            return;
        }

        if ($same_answers !== null && self::$summaries[$key][$same_answers][1] === $answers) {
            // what comes from the type of something else than $this isn't the same for two classes
            if ($journal->isSameAs(self::$summaries[$key][$same_answers][0])) {
                self::$summaries[$key][$same_answers][2] = true;
            } else {
                // the first analysis of a body does more, e.g. what it is the first one to look at
                self::$summaries[$key][$same_answers] = [$journal, $answers, false];
            }

            return;
        }

        self::$summaries[$key][] = [
            $journal,
            $answers,
            // a method called on another object may be the one the class has
            !self::isNamedElsewhere($class_storage) && !self::isOneWritten($codebase, $class_storage, $names),
        ];
    }

    /**
     * What $class_storage answers to the lookups of the journal, or null if one gives a member of its own, which is
     * where it is written
     */
    private static function getAnswers(
        Codebase $codebase,
        ClassLikeStorage $class_storage,
        TaintJournal $journal,
    ): ?string {
        $observed = $journal->observed;
        $observed['method'] += self::MAGIC_METHODS;

        if (self::isOneWritten($codebase, $class_storage, $observed)) {
            return null;
        }

        $answers = '';

        foreach ($observed as $kind => $names) {
            ksort($names);

            foreach ($names as $name => $_) {
                $answers .= $name . '=' . match ($kind) {
                    'method' => (string) ($class_storage->declaring_method_ids[$name] ?? '')
                        . '/' . (string) ($class_storage->appearing_method_ids[$name] ?? ''),
                    'property' => ($class_storage->declaring_property_ids[$name] ?? '')
                        . '/' . ($class_storage->appearing_property_ids[$name] ?? '')
                        . (isset($class_storage->property_taint_sources[$name]) ? '!' : '')
                        . ' ' . implode(' ', InstancePropertyAssignmentAnalyzer::getPropertyAncestors(
                            $codebase,
                            $class_storage->name,
                            (string) $name,
                        )),
                    'constant' => isset($class_storage->constants[$name]) ? '1' : '',
                    'ancestor' => isset(self::getAncestors($class_storage)[$name]) ? '1' : '',
                } . ' ';
            }
        }

        return str_replace(
            [$class_storage->name, strtolower($class_storage->name)],
            'static',
            $answers,
        );
    }

    /**
     * Whether the class or one extending it writes a member of the names
     *
     * @param Names $names
     */
    private static function isOneWritten(Codebase $codebase, ClassLikeStorage $class_storage, array $names): bool
    {
        if (TraitBodyReplays::hasOneOf($class_storage, $names)) {
            return true;
        }

        if (!$class_storage->has_children) {
            return false;
        }

        self::$descendants[$class_storage->name] ??= $codebase->classlikes->getDescendants($class_storage->name);

        foreach (self::$descendants[$class_storage->name] as $descendant) {
            if (TraitBodyReplays::hasOneOf($descendant, $names)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<array-key, string>
     * @psalm-mutation-free
     */
    private static function getAncestors(ClassLikeStorage $class_storage): array
    {
        return $class_storage->parent_classes + $class_storage->class_implements + $class_storage->used_traits;
    }

    /**
     * The ancestors the body names, or all of them if it does something with the object
     *
     * @param Names $names
     */
    private static function getAncestorsSeen(ClassLikeStorage $class_storage, array $names): string
    {
        $seen = '';
        $ancestors = self::getAncestors($class_storage);
        ksort($ancestors);

        foreach ($ancestors as $name_lc => $_) {
            $name_lc = (string) $name_lc;

            if ($names['escape'] !== []
                || isset($names['class'][substr($name_lc, (int) strrpos('\\' . $name_lc, '\\'))])
                || isset($names['import'][$name_lc])
            ) {
                $seen .= $name_lc . ' ';
            }
        }

        return $names['escape'] === [] ? $seen : hash('xxh128', $seen);
    }

    private static function getClassKey(Codebase $codebase, ClassLikeStorage $storage): ?string
    {
        if (array_key_exists($storage->name, self::$class_keys)) {
            return self::$class_keys[$storage->name];
        }

        self::$class_keys[$storage->name] = null;

        if (TraitBodyReplays::isSpecial($codebase, $storage)) {
            return null;
        }

        $fields = [];

        foreach (self::FIELDS as $field) {
            /** @var mixed */
            $fields[$field] = $storage->{$field};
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
     * Whether another file names the class: the type of a function the body calls may then be the class, which doesn't
     * come from $this
     */
    private static function isNamedElsewhere(ClassLikeStorage $class_storage): bool
    {
        if (self::$named_classes === null) {
            self::$named_classes = [];

            foreach (FileStorageProvider::getAll() as $file_storage) {
                self::$named_classes += array_diff_key(
                    array_fill_keys(array_keys($file_storage->referenced_classlikes), true),
                    $file_storage->classlikes_in_file,
                );

                if (count($file_storage->classlikes_in_file) > 1) {
                    self::$named_classes += array_intersect_key(
                        array_fill_keys(array_keys($file_storage->classlikes_in_file), true),
                        $file_storage->classlikes_in_file,
                    );
                }
            }
        }

        return isset(self::$named_classes[strtolower($class_storage->name)]);
    }

    /**
     * @psalm-capabilities write-globals
     */
    public static function clearCache(): void
    {
        self::$summaries = [];
        self::$class_keys = [];
        self::$descendants = [];
        self::$named_classes = null;
    }
}

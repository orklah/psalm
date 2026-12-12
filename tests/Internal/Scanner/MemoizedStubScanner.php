<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Scanner;

use Override;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpToken;
use Psalm\Codebase;
use Psalm\Config;
use Psalm\Internal\Analyzer\CommentAnalyzer;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Internal\Scanner\DocblockParser;
use Psalm\Internal\Scanner\FileScanner;
use Psalm\IssueBuffer;
use Psalm\Progress\Progress;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FileStorage;
use ReflectionClass;

use function array_change_key_case;
use function array_diff_key;
use function array_fill_keys;
use function array_filter;
use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function array_shift;
use function array_values;
use function class_exists;
use function class_implements;
use function class_parents;
use function dirname;
use function enum_exists;
use function explode;
use function get_object_vars;
use function hash;
use function in_array;
use function interface_exists;
use function is_array;
use function is_object;
use function is_resource;
use function ksort;
use function preg_split;
use function serialize;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trait_exists;
use function trim;
use function unserialize;

use const ARRAY_FILTER_USE_KEY;
use const PREG_SPLIT_NO_EMPTY;
use const T_COMMENT;
use const T_DOC_COMMENT;
use const T_VARIABLE;

/**
 * Scans each file of Psalm's `stubs` directory once per state of the codebase the scan depends on, and gives the
 * later scans from the same state what that one produced: every test case scans the same stubs again, which takes
 * most of its time.
 *
 * What a scan produces is kept serialized, so no test case shares an object with another one. The key holds all that
 * the scan reads:
 *  - the contents and the path of the stub, the settings of the config and of the codebase;
 *  - the storages, as they are before the scan, of the classes the stub declares and of the parents and interfaces of
 *    those that reflection registers first. The scanned snippet, the classes it made reflected and the earlier stubs
 *    are seen through them;
 *  - the state of every other class the stub may name, and of their ancestors: their constants, for instance, are the
 *    defaults of params;
 *  - the global constants the stub may name;
 *  - the files of the classes the earlier stubs declare, which are not queued for scanning again.
 *
 * The scan is a real one when the analysed code declares a class the stub may name, or when a plugin could take part
 * in it.
 *
 * A scan that depends on anything else is not kept. Populating the codebase isn't part of it.
 *
 * @psalm-type Scan = array{
 *     storages: string,
 *     storage_order: list<string>,
 *     kinds: list<array{'class'|'interface'|'trait'|'enum', string, ?string}>,
 *     reflected: array<string, bool>,
 *     queue: list<array{string, bool, bool}>,
 *     functions: list<string>,
 *     constants: list<string>,
 * }
 */
final class MemoizedStubScanner extends FileScanner
{
    /** In bytes of serialized storages: the least recently used scans go first */
    private const MAX_SIZE = 150_000_000;

    /** How many scans were replaced by the result of an earlier one */
    public static int $restored_scans = 0;

    /** @var array<string, Scan> by the hash of the settings and of the state, the last one used at the end */
    private static array $scans = [];

    private static int $size = 0;

    /**
     * The classes each stub declares, by the hash of its contents, with the parents and interfaces of the native ones
     *
     * @var array<string, array<lowercase-string, list<lowercase-string>>>
     */
    private static array $classlikes = [];

    /** @var array<string, array<string, int>> the words of the names and types of a stub, by the hash of its contents */
    private static array $words = [];

    #[Override]
    public function scan(
        Codebase $codebase,
        FileStorage $file_storage,
        bool $storage_from_cache = false,
        ?Progress $progress = null,
    ): void {
        if ($storage_from_cache || !$this->isMemoizable($codebase)) {
            parent::scan($codebase, $file_storage, $storage_from_cache, $progress);

            return;
        }

        $contents = $codebase->file_provider->getContents($this->file_path);
        $contents_hash = hash('xxh128', $contents);
        $declared = self::$classlikes[$contents_hash] ??= self::findClassLikes($contents);
        $words = self::$words[$contents_hash] ??= self::findWords($contents);
        $classlikes = self::getStorages($declared);
        $named_classlikes = self::getNamedStorages($codebase, $words, $classlikes);

        foreach ($classlikes + $named_classlikes as $storage) {
            if ($storage->user_defined) {
                parent::scan($codebase, $file_storage, $storage_from_cache, $progress);

                return;
            }
        }

        $serialized_classlikes = array_map(self::serializeClassLike(...), $classlikes);
        $key = $this->getSettingsKey($codebase, $contents_hash)
            . self::getStateKey($codebase, $serialized_classlikes, $named_classlikes, $words);
        $scan = self::$scans[$key] ?? null;

        if ($scan !== null) {
            unset(self::$scans[$key]);
            self::$scans[$key] = $scan;
            $progress?->debug('Deep scanning ' . $this->file_path . "\n");
            $this->restore($codebase, $file_storage, $scan);
            self::$restored_scans++;

            return;
        }

        $scan = $this->scanAndRecord($codebase, $file_storage, $progress, $serialized_classlikes);

        if ($scan !== null) {
            self::$scans[$key] = $scan;
            self::$size += strlen($scan['storages']);

            while (self::$size > self::MAX_SIZE && ($oldest = array_shift(self::$scans)) !== null) {
                self::$size -= strlen($oldest['storages']);
            }
        }
    }

    /**
     * @psalm-mutation-free
     */
    private function isMemoizable(Codebase $codebase): bool
    {
        return $this->will_analyze
            && $codebase->register_stub_files
            && $codebase->config === Config::getInstance()
            && str_starts_with(
                str_replace('\\', '/', $this->file_path),
                str_replace('\\', '/', dirname(__DIR__, 3)) . '/stubs/',
            )
            && $codebase->scanner->isStubFile($this->file_path)
            && !$codebase->config->eventDispatcher->hasScanHandlers();
    }

    /**
     * The classes $contents declares => for the native ones, all their parents and interfaces
     *
     * @return array<lowercase-string, list<lowercase-string>>
     */
    private static function findClassLikes(string $contents): array
    {
        $stmts = (new NodeTraverser(new NameResolver()))->traverse(
            (new ParserFactory())->createForNewestSupportedVersion()->parse($contents) ?? [],
        );
        $classlikes = [];

        foreach ((new NodeFinder())->findInstanceOf($stmts, ClassLike::class) as $classlike) {
            $name = $classlike->namespacedName?->toString();

            if ($name === null) {
                continue;
            }

            $ancestors = [];

            if (self::isNative($name)) {
                $parents = class_parents($name);
                $interfaces = class_implements($name);
                $ancestors = [
                    ...$parents === false ? [] : $parents,
                    ...$interfaces === false ? [] : $interfaces,
                ];
            }

            $classlikes[strtolower($name)] = array_map(strtolower(...), array_values($ancestors));
        }

        return $classlikes;
    }

    /**
     * @psalm-assert-if-true class-string $name
     */
    private static function isNative(string $name): bool
    {
        return (class_exists($name, false)
                || interface_exists($name, false)
                || trait_exists($name, false)
                || enum_exists($name, false))
            && (new ReflectionClass($name))->isInternal();
    }

    /**
     * The storages the scan may refine
     *
     * @param array<lowercase-string, list<lowercase-string>> $classlikes
     * @return array<string, ClassLikeStorage>
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    private static function getStorages(array $classlikes): array
    {
        $all = ClassLikeStorageProvider::getAll();
        $storages = array_intersect_key($all, $classlikes);

        // reflection builds the storage of a class without one from those of its parents
        foreach (array_diff_key($classlikes, $storages) as $ancestors) {
            $storages += array_intersect_key($all, array_fill_keys($ancestors, true));
        }

        ksort($storages);

        return $storages;
    }

    /**
     * The storages of the other classes the stub may name, in its code or its docblocks, and of their ancestors
     *
     * @param array<string, int> $words
     * @param array<string, ClassLikeStorage> $declared_classlikes
     * @return array<string, ClassLikeStorage>
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    private static function getNamedStorages(Codebase $codebase, array $words, array $declared_classlikes): array
    {
        $all = ClassLikeStorageProvider::getAll();
        $storages = array_filter(
            $all,
            static fn(string $name_lc): bool => self::isNamed($name_lc, $words),
            ARRAY_FILTER_USE_KEY,
        );

        foreach ($codebase->classlikes->getThreadData()[3] as $alias_lc => $name) {
            if (self::isNamed($alias_lc, $words)) {
                $storages += array_intersect_key($all, [strtolower($name) => true]);
            }
        }

        $level = $storages + $declared_classlikes;

        while ($level !== []) {
            $ancestors = [];

            foreach ($level as $storage) {
                $ancestors += $storage->parent_classes
                    + $storage->class_implements
                    + $storage->direct_class_interfaces
                    + $storage->parent_interfaces
                    + $storage->direct_interface_parents
                    + $storage->used_traits;

                if ($storage->parent_class !== null) {
                    $ancestors[strtolower($storage->parent_class)] = $storage->parent_class;
                }
            }

            $level = array_diff_key(array_intersect_key($all, $ancestors), $storages, $declared_classlikes);
            $storages += $level;
        }

        $storages = array_diff_key($storages, $declared_classlikes);
        ksort($storages);

        return $storages;
    }

    /**
     * Whether all the parts of the name are words of the stub, however it writes the name: imported, relative…
     *
     * @param array<string, int> $words
     * @psalm-pure
     */
    private static function isNamed(string $name, array $words): bool
    {
        foreach (explode('\\', $name) as $part) {
            if (!isset($words[$part])) {
                return false;
            }
        }

        return true;
    }

    /**
     * What the scan may read of a class it doesn't refine: not its members, but for their names and its constants
     *
     * @psalm-mutation-free
     */
    private static function describeNamedClassLike(ClassLikeStorage $storage): array
    {
        $description = get_object_vars($storage);
        $description['methods'] = [
            array_keys($storage->methods),
            // a comparison of types reads them
            array_intersect_key($storage->methods, ['__invoke' => true, '__tostring' => true]),
        ];
        $description['properties'] = array_keys($storage->properties);

        return array_diff_key($description, [
            'dependent_classlikes' => true,
            'declaring_method_ids' => true,
            'appearing_method_ids' => true,
            'overridden_method_ids' => true,
            'inheritable_method_ids' => true,
            'documenting_method_ids' => true,
            'declaring_property_ids' => true,
            'appearing_property_ids' => true,
            'inheritable_property_ids' => true,
            'overridden_property_ids' => true,
        ]);
    }

    /**
     * Without the descendants of the class, which the scan only makes populated again
     */
    private static function serializeClassLike(ClassLikeStorage $storage): string
    {
        $storage = clone $storage;
        $storage->dependent_classlikes = [];

        return serialize($storage);
    }

    /**
     * Makes the descendants of a class populated again, as ClassLikeNodeScanner does when a stub refines the class
     *
     * @return array<string, true> their names
     */
    private static function repopulateDescendants(Codebase $codebase, ClassLikeStorage $storage): array
    {
        $provider = $codebase->classlike_storage_provider;
        $descendants = [];
        $level = $storage->dependent_classlikes;

        while ($level !== []) {
            $next_level = [];

            foreach ($level as $name_lc => $_) {
                $descendants[$name_lc] = true;

                if ($provider->has($name_lc)) {
                    $descendant = $provider->get($name_lc);
                    $descendant->populated = false;
                    $provider->makeNew($name_lc);
                    $next_level += $descendant->dependent_classlikes;
                }
            }

            $level = array_diff_key($next_level, $descendants);
        }

        return $descendants;
    }

    private function getSettingsKey(Codebase $codebase, string $contents_hash): string
    {
        $config = $codebase->config;
        $config_settings = self::getSettings($config);
        // a scan only looks for its own file in it
        unset($config_settings['internal_stubs']);

        return hash('xxh128', serialize([
            $this->file_path,
            $this->file_name,
            $contents_hash,
            $config::class,
            $config_settings,
            in_array($this->file_path, $config->internal_stubs, true),
            self::getSettings($codebase),
            $codebase->mayRunTaintAnalysis(),
            $codebase->exportCustomTaints(),
        ]));
    }

    /**
     * @return array<array-key, mixed> the public properties without any object
     * @psalm-pure
     */
    private static function getSettings(object $object): array
    {
        return array_filter(
            get_object_vars($object),
            static fn(mixed $value): bool => !self::holdsAnObject($value),
        );
    }

    /**
     * @psalm-pure
     */
    private static function holdsAnObject(mixed $value): bool
    {
        return is_array($value)
            ? array_filter($value, self::holdsAnObject(...)) !== []
            : is_object($value) || is_resource($value);
    }

    /**
     * @param array<string, string> $serialized_classlikes
     * @param array<string, ClassLikeStorage> $named_classlikes
     * @param array<string, int> $words
     */
    private static function getStateKey(
        Codebase $codebase,
        array $serialized_classlikes,
        array $named_classlikes,
        array $words,
    ): string {
        $is_named = static fn(string $name): bool => self::isNamed(strtolower($name), $words);
        $file_constants = [];
        foreach (FileStorageProvider::getAll() as $file_storage) {
            $file_constants += $file_storage->constants + $file_storage->unresolved_constants;
        }
        $scanner_data = $codebase->scanner->getThreadData();
        $stub_classlike_files = array_filter(
            $scanner_data[5],
            static fn(string $file_path): bool => str_ends_with($file_path, '.phpstub'),
        );
        $deep_scanned = array_intersect_key($scanner_data[6], $stub_classlike_files);
        ksort($stub_classlike_files);
        ksort($deep_scanned);

        return hash('xxh128', serialize([
            $serialized_classlikes,
            // those waiting to be populated
            array_keys(array_intersect_key($serialized_classlikes, $codebase->classlike_storage_provider->getNew())),
            $stub_classlike_files,
            $deep_scanned,
            array_map(self::describeNamedClassLike(...), $named_classlikes),
            // the classes known by their name only
            array_filter(
                array_diff_key(
                    array_filter($codebase->classlikes->getThreadData()[0]),
                    $serialized_classlikes,
                    $named_classlikes,
                ),
                $is_named,
                ARRAY_FILTER_USE_KEY,
            ),
            $codebase->classlikes->getThreadData()[3],
            array_filter($codebase->getAllStubbedConstants(), $is_named, ARRAY_FILTER_USE_KEY),
            array_filter($codebase->getAllUnresolvedGlobalConstants(), $is_named, ARRAY_FILTER_USE_KEY),
            array_filter($file_constants, $is_named, ARRAY_FILTER_USE_KEY),
            array_intersect_key(
                array_change_key_case($codebase->config->getPredefinedConstants()),
                $words,
            ),
        ]));
    }

    /**
     * @param array<string, string> $serialized_classlikes the storages the scan may read, before it
     * @return Scan|null null if what the scan did can't be told from what was done before it
     */
    private function scanAndRecord(
        Codebase $codebase,
        FileStorage $file_storage,
        ?Progress $progress,
        array $serialized_classlikes,
    ): ?array {
        $provider = $codebase->classlike_storage_provider;
        $scanner = $codebase->scanner;
        $earlier_storages = ClassLikeStorageProvider::getAll();
        $earlier_new_storages = $provider->getNew();
        $earlier_reflected = $scanner->getThreadData()[8];
        $earlier_taint_count = $codebase->taint_count;
        $earlier_issues = IssueBuffer::getIssuesData();
        $earlier_starts = $codebase->constructor_argument_starts;
        $codebase->constructor_argument_starts = null;
        $earlier_queue = $scanner->takeQueue();

        // a class of the analysed code is not queued: record that the stub queues it, for the code that has none
        [5 => $classlike_files, 6 => $deep_scanned] = $scanner->getThreadData();
        $hidden_files = array_filter(
            $classlike_files,
            static fn(string $file_path): bool => !str_ends_with($file_path, '.phpstub'),
        );
        foreach ($hidden_files as $name_lc => $_) {
            $scanner->removeClassLike($name_lc);
        }

        try {
            parent::scan($codebase, $file_storage, false, $progress);
        } finally {
            $scanner_data = $scanner->getThreadData();
            [$files, $classes, $deep_classes] = $scanner->takeQueue();
            $queue = [];
            [$queued_files, $queued_classes, $queued_deep_classes] = $earlier_queue;
            foreach ($classes as $name_lc => $name) {
                $deep = isset($deep_classes[$name_lc]);
                $store_failure = $scanner_data[4][$name] ?? true;
                $queue[] = [$name, $deep, $store_failure];

                if (isset($hidden_files[$name_lc]) && (!$deep || isset($deep_scanned[$name_lc]))) {
                    unset($deep_classes[$name_lc]);

                    continue;
                }

                // as Scanner::queueClassLikeForScanning() does
                if (!isset($queued_classes[$name_lc]) || $store_failure) {
                    $queued_classes[$name_lc] = $name;
                }
            }
            $scanner->restoreQueue([
                $queued_files + $files,
                $queued_classes,
                $queued_deep_classes + $deep_classes,
            ]);
            foreach ($hidden_files as $name_lc => $file_path) {
                $scanner->setClassLikeFilePath($name_lc, $file_path);
            }
            $scanner->addThreadData(
                [[], [], [], [], [], [], array_intersect_key($deep_scanned, $hidden_files), [], [], [], []],
            );
        }

        // a string start resolved from the `new` of every class scanned so far
        $read_all_storages = $codebase->constructor_argument_starts !== null;
        $codebase->constructor_argument_starts ??= $earlier_starts;

        if ($read_all_storages
            || $files !== []
            || $file_storage->has_visitor_issues
            || $file_storage->classlike_aliases !== []
            || $codebase->taint_count !== $earlier_taint_count
            || IssueBuffer::getIssuesData() !== $earlier_issues
        ) {
            return null;
        }

        $storages = ClassLikeStorageProvider::getAll();
        $created = array_diff_key($storages, $earlier_storages);
        $touched = $created;
        foreach ($serialized_classlikes as $name_lc => $serialized) {
            if ($storages[$name_lc] !== $earlier_storages[$name_lc]) {
                return null;
            }
            if (self::serializeClassLike($storages[$name_lc]) !== $serialized) {
                $touched[$name_lc] = $storages[$name_lc];
            }
        }

        $repopulated = [];
        foreach (array_intersect_key($file_storage->classlikes_in_file, $serialized_classlikes) as $name_lc => $_) {
            $repopulated += self::repopulateDescendants($codebase, $storages[$name_lc]);
        }
        $new_storages = array_diff_key($provider->getNew(), $earlier_new_storages);

        if (array_diff_key($new_storages, $touched, $repopulated) !== []) {
            return null;
        }

        $constants = array_keys(array_filter(
            $file_storage->constants,
            static fn(string $name): bool
                => $codebase->getStubbedConstantType($name) === $file_storage->constants[$name],
            ARRAY_FILTER_USE_KEY,
        ));
        $functions = [];
        $global_functions = $codebase->functions->getAllStubbedFunctions();
        foreach ($file_storage->functions as $function_id => $storage) {
            if (($global_functions[$function_id] ?? null) === $storage) {
                $functions[] = $function_id;
            }
        }

        return [
            'storages' => serialize([$file_storage, $touched]),
            'storage_order' => array_keys(array_intersect_key($new_storages, $touched)),
            'kinds' => $this->getKinds($file_storage, $created, $storages),
            'reflected' => array_diff_key($scanner_data[8], $earlier_reflected),
            'queue' => $queue,
            'functions' => $functions,
            'constants' => $constants,
        ];
    }

    /**
     * The names the scan gave the codebase, with their kind and the file declaring them, in order: reflection
     * registers a class before its stub does
     *
     * @param array<string, ClassLikeStorage> $created
     * @param array<string, ClassLikeStorage> $storages
     * @return list<array{'class'|'interface'|'trait'|'enum', string, ?string}>
     */
    private function getKinds(FileStorage $file_storage, array $created, array $storages): array
    {
        $kinds = [];

        foreach ($created as $storage) {
            if (self::isNative($storage->name)) {
                $reflection = new ReflectionClass($storage->name);
                $kinds[] = [
                    $reflection->isInterface() ? 'interface' : ($reflection->isTrait() ? 'trait' : 'class'),
                    $storage->name,
                    null,
                ];
            }
        }

        foreach ($file_storage->classlikes_in_file as $name_lc => $name) {
            $storage = $storages[$name_lc];
            $kinds[] = [
                match (true) {
                    $storage->is_interface => 'interface',
                    $storage->is_trait => 'trait',
                    $storage->is_enum => 'enum',
                    default => 'class',
                },
                $name,
                $this->file_path,
            ];
        }

        return $kinds;
    }

    /**
     * The lowercase words of the code and of the types of the docblocks: every name the scan may look up is made of them
     *
     * @return array<string, int>
     */
    private static function findWords(string $contents): array
    {
        $text = '';

        foreach (PhpToken::tokenize($contents) as $token) {
            if ($token->is(T_DOC_COMMENT)) {
                foreach (DocblockParser::parse($token->text, 0)->tags as $tag => $lines) {
                    foreach ($lines as $line) {
                        // a description follows the type
                        $text .= ' ' . (in_array($tag, ['param', 'return', 'var'], true) && trim($line) !== ''
                            ? CommentAnalyzer::splitDocLine($line)[0]
                            : $line);
                    }
                }
            } elseif (!$token->is([T_COMMENT, T_VARIABLE])) {
                $text .= ' ' . $token->text;
            }
        }

        return array_flip(preg_split('/[^\w\x80-\xff]+/', strtolower($text), -1, PREG_SPLIT_NO_EMPTY));
    }

    /**
     * @param Scan $scan
     */
    private function restore(Codebase $codebase, FileStorage $file_storage, array $scan): void
    {
        /** @var array{FileStorage, array<string, ClassLikeStorage>} $storages */
        $storages = unserialize($scan['storages']);
        [$scanned_file_storage, $classlike_storages] = $storages;
        self::copyProperties($scanned_file_storage, $file_storage);

        $provider = $codebase->classlike_storage_provider;
        $refined = [];
        foreach ($classlike_storages as $name_lc => $storage) {
            if ($provider->has($name_lc)) {
                $refined[$name_lc] = $provider->get($name_lc);
                $storage->dependent_classlikes = $refined[$name_lc]->dependent_classlikes;
                self::copyProperties($storage, $refined[$name_lc]);
            }
        }
        foreach ($scan['storage_order'] as $name_lc) {
            if (!isset($refined[$name_lc])) {
                $provider->addMore([$name_lc => $classlike_storages[$name_lc]], [], $codebase->analysis_php_version_id);

                continue;
            }

            $provider->makeNew($name_lc);

            if (isset($file_storage->classlikes_in_file[$name_lc])) {
                self::repopulateDescendants($codebase, $refined[$name_lc]);
            }
        }

        // before the classes of the stub get its path: the scan queued some before it reached their declaration. The
        // classes of the properties of a class are in the queue themselves: no need to queue them along with it.
        $phantom_classes = [];
        foreach ($scan['queue'] as [$name]) {
            $phantom_classes[strtolower($name)] = true;
        }
        foreach ($scan['queue'] as [$name, $deep, $store_failure]) {
            $codebase->scanner->queueClassLikeForScanning($name, $deep, $store_failure, $phantom_classes);
        }

        foreach ($scan['kinds'] as [$kind, $name, $file_path]) {
            match ($kind) {
                'class' => $codebase->classlikes->addFullyQualifiedClassName($name, $file_path),
                'interface' => $codebase->classlikes->addFullyQualifiedInterfaceName($name, $file_path),
                'trait' => $codebase->classlikes->addFullyQualifiedTraitName($name, $file_path),
                'enum' => $codebase->classlikes->addFullyQualifiedEnumName($name, $file_path),
            };
        }

        $codebase->scanner->addThreadData([[], [], [], [], [], [], [], [], $scan['reflected'], [], []]);
        foreach ($scan['functions'] as $function_id) {
            $codebase->functions->addGlobalFunction($function_id, $file_storage->functions[$function_id]);
        }
        foreach ($scan['constants'] as $name) {
            $codebase->addGlobalConstantType($name, $file_storage->constants[$name]);
            if (isset($file_storage->deprecated_constants[$name])) {
                $codebase->addDeprecatedGlobalConstant($name);
            }
            if (isset($file_storage->unresolved_constants[$name])) {
                $codebase->addUnresolvedGlobalConstant($name, $file_storage->unresolved_constants[$name]);
            }
        }
    }

    /**
     * Other storages and the populator refer to the object that exists
     */
    private static function copyProperties(object $from, object $to): void
    {
        /** @var mixed $value */
        foreach (get_object_vars($from) as $name => $value) {
            $to->$name = $value;
        }
    }
}

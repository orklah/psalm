<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Scanner;

use Override;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Psalm\Codebase;
use Psalm\Config;
use Psalm\Internal\EventDispatcher;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Scanner\FileScanner;
use Psalm\IssueBuffer;
use Psalm\Progress\Progress;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FileStorage;
use ReflectionClass;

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
use function get_object_vars;
use function hash;
use function in_array;
use function interface_exists;
use function is_array;
use function is_object;
use function is_resource;
use function ksort;
use function preg_match_all;
use function serialize;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function trait_exists;
use function unserialize;

use const ARRAY_FILTER_USE_KEY;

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
 *  - the files of the classes the earlier stubs declare, which are not queued for scanning again.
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

    /** @var array<string, array<string, int>> the lowercase names a stub contains, by the hash of its contents */
    private static array $names = [];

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
        $classlikes = self::getStorages(self::$classlikes[$contents_hash] ??= self::findClassLikes($contents));

        if ($classlikes === null) {
            parent::scan($codebase, $file_storage, $storage_from_cache, $progress);

            return;
        }

        $names = self::$names[$contents_hash] ??= self::findNames($contents);
        $serialized_classlikes = array_map(self::serializeClassLike(...), $classlikes);
        $key = $this->getSettingsKey($codebase, $contents_hash)
            . self::getStateKey($codebase, $serialized_classlikes);
        $scan = self::$scans[$key] ?? null;

        if ($scan !== null) {
            unset(self::$scans[$key]);
            self::$scans[$key] = $scan;
            $progress?->debug('Deep scanning ' . $this->file_path . "\n");
            $this->restore($codebase, $file_storage, $scan);
            self::$restored_scans++;

            return;
        }

        $scan = $this->scanAndRecord($codebase, $file_storage, $progress, $names, $serialized_classlikes);

        if ($scan !== null) {
            self::$scans[$key] = $scan;
            self::$size += strlen($scan['storages']);

            while (self::$size > self::MAX_SIZE && ($oldest = array_shift(self::$scans)) !== null) {
                self::$size -= strlen($oldest['storages']);
            }
        }
    }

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
            // a plugin sees the classes of the stubs as they are scanned
            && (((array) $codebase->config->eventDispatcher)["\0" . EventDispatcher::class . "\0after_visit_classlikes"]
                ?? null) === [];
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

            if ($name !== null) {
                $classlikes[strtolower($name)] = self::isNative($name)
                    ? array_map(strtolower(...), array_values([...class_parents($name), ...class_implements($name)]))
                    : [];
            }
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
     * The storages the scan may read
     *
     * @param array<lowercase-string, list<lowercase-string>> $classlikes
     * @return array<string, ClassLikeStorage>|null null if the analysed code declares one of the classes
     */
    private static function getStorages(array $classlikes): ?array
    {
        $all = ClassLikeStorageProvider::getAll();
        $storages = array_intersect_key($all, $classlikes);

        // reflection builds the storage of a class without one from those of its parents
        foreach (array_diff_key($classlikes, $storages) as $ancestors) {
            $storages += array_intersect_key($all, array_fill_keys($ancestors, true));
        }

        foreach ($storages as $storage) {
            if ($storage->user_defined) {
                return null;
            }
        }

        ksort($storages);

        return $storages;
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
        ]));
    }

    /**
     * @return array<string, mixed> the public properties without any object
     */
    private static function getSettings(object $object): array
    {
        return array_filter(get_object_vars($object), self::holdsNoObject(...));
    }

    private static function holdsNoObject(mixed $value): bool
    {
        if (is_array($value)) {
            /** @psalm-suppress MixedAssignment */
            foreach ($value as $item) {
                if (!self::holdsNoObject($item)) {
                    return false;
                }
            }
        }

        return !is_object($value) && !is_resource($value);
    }

    /**
     * @param array<string, string> $serialized_classlikes
     */
    private static function getStateKey(Codebase $codebase, array $serialized_classlikes): string
    {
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
            $codebase->classlikes->getThreadData()[3],
        ]));
    }

    /**
     * @param array<string, int> $names the lowercase names the stub contains
     * @param array<string, string> $serialized_classlikes the storages the scan may read, before it
     * @return Scan|null null if what the scan did can't be told from what was done before it
     */
    private function scanAndRecord(
        Codebase $codebase,
        FileStorage $file_storage,
        ?Progress $progress,
        array $names,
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
            array_intersect_key($classlike_files, $names),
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
     * @return array<string, int>
     * @psalm-pure
     */
    private static function findNames(string $contents): array
    {
        preg_match_all('/[a-z_\x80-\xff][\w\x80-\xff]*(?:\\\\[\w\x80-\xff]+)*/', strtolower($contents), $matches);

        return array_flip($matches[0]);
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
        /** @psalm-suppress MixedAssignment */
        foreach (get_object_vars($from) as $name => $value) {
            $to->$name = $value;
        }
    }
}

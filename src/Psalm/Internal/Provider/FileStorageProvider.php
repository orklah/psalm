<?php

declare(strict_types=1);

namespace Psalm\Internal\Provider;

use InvalidArgumentException;
use Psalm\Internal\Analyzer\Statements\Expression\IncludeAnalyzer;
use Psalm\Internal\Codebase\Functions;
use Psalm\Storage\FileStorage;

use function array_intersect_key;
use function getcwd;
use function in_array;
use function lstat;
use function scandir;
use function strtolower;
use function strtoupper;

use const DIRECTORY_SEPARATOR;
use const PHP_OS_FAMILY;

/**
 * @internal
 */
final class FileStorageProvider
{
    /**
     * A list of data useful to analyse files
     * Storing this statically is much faster (at least in PHP 7.2.1)
     *
     * @var array<string, FileStorage>
     */
    private static array $storage = [];

    /**
     * A list of data useful to analyse new files
     * Storing this statically is much faster (at least in PHP 7.2.1)
     *
     * @var array<string, FileStorage>
     */
    private static array $new_storage = [];

    /**
     * The keys that are not the lowercase path of their file
     *
     * @var array<lowercase-string, array<string, true>>
     */
    private static array $keys_by_lowercase_path = [];

    /**
     * Whether two paths that differ only in case are two files: null until the file system is asked
     */
    public static ?bool $case_sensitive_paths = null;

    public function __construct(public ?FileStorageCacheProvider $cache = null)
    {
        self::$case_sensitive_paths ??= self::isFileSystemCaseSensitive();
    }

    /**
     * What the tables of files know a file by: the other spellings of its path share it where the file system ignores
     * case
     *
     * @psalm-capabilities read-globals
     */
    public static function key(string $file_path): string
    {
        return self::$case_sensitive_paths ? $file_path : strtolower($file_path);
    }

    /**
     * Whether the working directory holds two entries if their names differ only in case
     */
    private static function isFileSystemCaseSensitive(): bool
    {
        $dir = (string) getcwd();
        $names = @scandir($dir) ?: [];

        foreach ($names as $name) {
            $other_name = strtoupper($name) === $name ? strtolower($name) : strtoupper($name);

            if ($other_name !== $name) {
                // a link is not followed: one to a missing file would look like a missing entry
                return in_array($other_name, $names, true)
                    || @lstat($dir . DIRECTORY_SEPARATOR . $other_name) === false;
            }
        }

        return !in_array(PHP_OS_FAMILY, ['Windows', 'Darwin'], true);
    }

    /**
     * @psalm-capabilities read-globals
     */
    public function get(string $file_path): FileStorage
    {
        return self::$storage[self::$case_sensitive_paths ? $file_path : strtolower($file_path)]
            ?? throw new InvalidArgumentException('Could not get file storage for ' . $file_path);
    }

    /**
     * Like get(), but null for a file that is not scanned, or no longer: the storages of the files that reached it
     * still name it when it is deleted
     *
     * @psalm-capabilities read-globals
     */
    public function find(string $file_path): ?FileStorage
    {
        return self::$storage[self::$case_sensitive_paths ? $file_path : strtolower($file_path)] ?? null;
    }

    /**
     * The storages of the files with this path in lowercase, which the ids of their closures start with
     *
     * @return array<string, FileStorage>
     * @psalm-capabilities read-globals
     */
    public function findByLowercasePath(string $lowercase_path): array
    {
        $storages = [];

        foreach ([$lowercase_path => true] + (self::$keys_by_lowercase_path[$lowercase_path] ?? []) as $key => $_) {
            if (isset(self::$storage[$key])) {
                $storages[$key] = self::$storage[$key];
            }
        }

        return $storages;
    }

    /**
     * @psalm-capabilities read-props|write-props|write-refs|read-globals|write-globals
     */
    public function remove(string $file_path): void
    {
        unset(self::$storage[self::key($file_path)]);

        // the copy in the cache's memory was populated in place, a rescan of the file must not get it back
        $this->cache?->evict($file_path);
    }

    public function has(string $file_path, ?string $file_contents = null): bool
    {
        $original_file_path = $file_path;
        $file_path = self::key($file_path);

        if (isset(self::$storage[$file_path])) {
            return true;
        }

        if ($file_contents === null) {
            return false;
        }

        if (!$this->cache) {
            return false;
        }

        $cached_value = $this->cache->getLatestFromCache($file_path, $file_contents);

        if (!$cached_value) {
            return false;
        }

        // the cache doesn't tell the spellings of a path apart, but the locations in the storage, and the storages of
        // the class-likes in the file, have the spelling they were scanned with
        if ($cached_value->file_path !== $original_file_path
            || !IncludeAnalyzer::hasCurrentIncludePaths($cached_value)
        ) {
            // the scan replaces the entry, which the cache would otherwise skip as already stored
            $this->cache->forget($file_path);

            return false;
        }

        self::add($file_path, $cached_value);

        return true;
    }

    /**
     * Whether scanning the file is likely to find its storage ready: it is in memory, or cached for its contents
     */
    public function isCached(string $file_path, FileProvider $file_provider): bool
    {
        return isset(self::$storage[self::key($file_path)])
            || ($this->cache !== null && $this->cache->hasEntry($file_path, $file_provider));
    }

    /**
     * @return array<string, FileStorage>
     * @psalm-external-mutation-free
     */
    public static function getAll(): array
    {
        return self::$storage;
    }

    /**
     * @return array<string, FileStorage>
     * @psalm-capabilities read-globals
     */
    public function getNew(): array
    {
        return self::$new_storage;
    }

    /**
     * @param array<string, FileStorage> $more the storages another process scanned
     * @psalm-capabilities read-props|write-props|write-refs|read-globals|write-globals
     */
    public function addMore(array $more, Functions $functions): void
    {
        foreach ($more as $key => $storage) {
            if (isset(self::$storage[$key])) {
                $functions->replaceGlobalFunctions(self::$storage[$key], $storage);
            }

            self::indexKey($key);

            $this->cache?->replace($storage);
        }

        self::$new_storage = [...self::$new_storage, ...$more];
        self::$storage = [...self::$storage, ...$more];
    }

    /**
     * Marks a file that is already scanned like one whose scan found an issue: it is not analysed
     */
    public function setHasVisitorIssues(string $file_path): void
    {
        $storage = self::$storage[self::key($file_path)] ?? null;

        if ($storage !== null) {
            $storage->has_visitor_issues = true;
            $this->cache?->forget($file_path);
        }
    }

    /**
     * Puts the storages in the order a single process would have created them, once those of the scanning processes
     * are added: which of several declarations of a constant is used depends on it.
     *
     * @param array<string, FileStorage> $earlier the storages from before the scanning processes started
     * @param array<string, FileStorage> $earlier_new the new ones among them
     * @param array<string, string> $scanned_files the paths of the scanned files as keys, in the order of the scan
     * @psalm-capabilities read-globals|write-globals
     */
    public function orderScanned(array $earlier, array $earlier_new, array $scanned_files): void
    {
        $ordered = array_intersect_key(self::$storage, $earlier);
        $ordered_new = array_intersect_key(self::$new_storage, $earlier_new);

        foreach ($scanned_files as $file_path => $_) {
            $key = self::key($file_path);

            if (isset(self::$storage[$key])) {
                $ordered[$key] = self::$storage[$key];
            }

            if (isset(self::$new_storage[$key])) {
                $ordered_new[$key] = self::$new_storage[$key];
            }
        }

        self::$storage = $ordered + self::$storage;
        self::$new_storage = $ordered_new + self::$new_storage;
    }

    /**
     * @psalm-capabilities read-globals|write-globals
     */
    public function create(string $file_path): FileStorage
    {
        $key = self::key($file_path);

        $storage = new FileStorage($file_path);
        self::add($key, $storage);

        return $storage;
    }

    /**
     * @psalm-capabilities read-globals|write-globals
     */
    private static function add(string $key, FileStorage $storage): void
    {
        self::$storage[$key] = $storage;
        self::$new_storage[$key] = $storage;
        self::indexKey($key);
    }

    /**
     * @psalm-capabilities read-globals|write-globals
     */
    private static function indexKey(string $key): void
    {
        $lowercase_path = strtolower($key);

        if ($lowercase_path !== $key) {
            self::$keys_by_lowercase_path[$lowercase_path][$key] = true;
        }
    }

    /**
     * @psalm-capabilities write-globals
     */
    public static function deleteAll(): void
    {
        self::$storage = [];
        self::$keys_by_lowercase_path = [];
    }

    /**
     * @psalm-capabilities write-globals
     */
    public static function populated(): void
    {
        self::$new_storage = [];
    }
}

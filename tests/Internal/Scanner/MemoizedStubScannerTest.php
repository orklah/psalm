<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Scanner;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Internal\Scanner\FileScanner;
use Psalm\Tests\TestCase;
use Psalm\Tests\TestConfig;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

use function array_keys;
use function array_map;
use function dirname;
use function file_get_contents;
use function is_array;
use function is_object;
use function ksort;
use function serialize;

use const DIRECTORY_SEPARATOR;

/**
 * The test cases reuse the scans of the stubs (see MemoizedStubScanner): they must see what a scan gives
 */
final class MemoizedStubScannerTest extends TestCase
{
    private const NATIVE_CLASSES_OF_A_SNIPPET = '<?php
        final class Failure extends RuntimeException {}

        /** @implements IteratorAggregate<int, string> */
        final class Names implements IteratorAggregate, Countable {
            /** @var ArrayObject<int, string> */
            private ArrayObject $names;

            public function __construct() {
                $this->names = new ArrayObject();
            }

            public function getIterator(): Iterator {
                return new ArrayIterator($this->names->getArrayCopy());
            }

            public function count(): int {
                return (new SplObjectStorage())->count();
            }
        }';

    /**
     * @return iterable<string, array{string, string, 2?: string, 3?: bool, 4?: bool, 5?: class-string}>
     * @psalm-pure
     */
    public static function providerCodebases(): iterable
    {
        yield 'noClass' => ['7.4', '<?php echo 1;'];
        yield 'preloadedStubs' => ['8.1', '<?php echo 1;', '<?php echo 1;', true];
        yield 'taintAnalysis' => [
            '8.0',
            '<?php throw new Exception("a");',
            '<?php throw new Exception("a");',
            false,
            true,
        ];
        yield 'reflectedClasses' => [
            '8.3',
            '<?php throw new LogicException((new DateTime())->format("c"));',
            '<?php echo 1;',
            true,
        ];
        yield 'extendedClasses' => [
            '8.4',
            self::NATIVE_CLASSES_OF_A_SNIPPET,
            '<?php echo count(new ArrayObject());',
            true,
        ];
        yield 'newestVersion' => ['8.6', '<?php echo count(new ArrayObject());', '<?php echo 1;', true, true];
        // BcMath\Number::round(mode: \RoundingMode::HalfAwayFromZero)
        yield 'classWhoseConstantIsTheDefaultOfAParam' => [
            '8.5',
            '<?php function f(Random\IntervalBoundary $boundary): string { return $boundary->name; }',
            '<?php function f(RoundingMode $mode): string { return $mode->name; }',
        ];
        yield 'probeNoEnum' => ['8.5', '<?php echo 1;', '<?php function f(RoundingMode $mode): string { return $mode->name; }'];
        yield 'probeUnitEnum' => ['8.5', '<?php function f(Random\IntervalBoundary $boundary): string { return $boundary->name; }', '<?php function f(RoundingMode $mode, UnitEnum $e): string { return $mode->name; }'];
        // a param of the functions of the namespace defaults to the constant, the global one unless it is declared there
        yield 'constantThatIsTheDefaultOfAParam' => [
            '8.6',
            '<?php echo 1;',
            '<?php namespace Openssl; const OPENSSL_ENCODING_PEM = "a";',
        ];
        // the stubs declare or name all of them
        yield 'classesOfTheStubs' => [
            '8.6',
            '<?php interface Stringable { public function __toString(): string; } class SplObjectStorage {}',
            '<?php namespace Uri\Rfc3986; enum UriType { case Other; }',
        ];
        yield 'stringInterpreter' => [
            '8.1',
            '<?php echo DateTimeInterface::ATOM;',
            '<?php echo DateTimeInterface::ATOM;',
            false,
            false,
            ShoutingStringInterpreter::class,
        ];
    }

    /**
     * @param string $earlier_code the code of the case whose scans of the stubs are reused
     * @param class-string|null $earlier_plugin
     */
    #[DataProvider('providerCodebases')]
    public function testAReusedScanGivesTheSameCodebase(
        string $php_version,
        string $code,
        ?string $earlier_code = null,
        bool $preload = false,
        bool $taint_analysis = false,
        ?string $earlier_plugin = null,
    ): void {
        $scan =
            /**
             * @param class-string|null $plugin
             * @return array<string, array<string>>
             */
            fn(string $code, bool $memoize, ?string $plugin = null): array
                => $this->getScannedCodebase($php_version, $code, $preload, $taint_analysis, $memoize, $plugin);

        $scanned = $scan($code, false);
        $scan($earlier_code ?? $code, true, $earlier_plugin);
        $recorded = $scan($code, true);

        $restored_scans = MemoizedStubScanner::$restored_scans;
        $restored = $scan($code, true);
        self::assertGreaterThan($restored_scans, MemoizedStubScanner::$restored_scans);

        foreach ($scanned as $part => $expected) {
            self::assertSame($expected, $recorded[$part], $part);
            self::assertSame($expected, $restored[$part], $part);
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     * @psalm-pure
     */
    public static function providerQueuedClasses(): iterable
    {
        // Uri\Rfc3986\Uri::getUriType(): ?UriType
        yield 'classNamedRelatively' => [
            'PhpVersionedClasses.phpstub',
            'uri\rfc3986\uritype',
            '<?php enum UriType { case Other; }',
            '<?php namespace Uri\Rfc3986; enum UriType { case Other; }',
        ];
        // the stub doesn't name the interface of its __toString() methods
        yield 'classNotNamed' => [
            'extensions' . DIRECTORY_SEPARATOR . 'decimal.phpstub',
            'stringable',
            '<?php interface Other { public function __toString(): string; }',
            '<?php interface Stringable { public function __toString(): string; }',
        ];
    }

    /**
     * A scan queues the classes of the stub, except one the analysed code declares
     */
    #[DataProvider('providerQueuedClasses')]
    public function testAReusedScanQueuesTheSameClasses(
        string $stub,
        string $class,
        string $code,
        string $declaring_code,
    ): void {
        $queue = $this->getQueueOfAStub($stub, $code, false);
        $declaring_queue = $this->getQueueOfAStub($stub, $declaring_code, false);
        self::assertArrayHasKey($class, $queue);
        self::assertArrayNotHasKey($class, $declaring_queue);

        foreach ([1, 2] as $_) {
            self::assertSame($declaring_queue, $this->getQueueOfAStub($stub, $declaring_code, true));
            self::assertSame($queue, $this->getQueueOfAStub($stub, $code, true));
        }
    }

    public function testEveryStubCanBeRead(): void
    {
        $directory = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'stubs';
        $stubs = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        /** @var SplFileInfo $stub */
        foreach ($stubs as $stub) {
            self::assertNotSame(
                [[], []],
                MemoizedStubScanner::readStub((string) file_get_contents($stub->getPathname())),
                $stub->getPathname(),
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function getQueueOfAStub(string $stub, string $code, bool $memoize): array
    {
        $this->tearDown();
        $this->setUp();
        $this->project_analyzer->setPhpVersion('8.6', 'tests');
        $codebase = $this->project_analyzer->getCodebase();
        $this->addFile(self::$src_dir_path . 'somefile.php', $code);
        $codebase->addFilesToAnalyze([self::$src_dir_path . 'somefile.php' => self::$src_dir_path . 'somefile.php']);
        $codebase->scanFiles();

        $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'stubs' . DIRECTORY_SEPARATOR . $stub;
        $codebase->register_stub_files = true;
        $codebase->scanner->addStubFileToDeepScan($path);
        $scanner = $memoize ? new MemoizedStubScanner($path, $stub, true) : new FileScanner($path, $stub, true);
        $scanner->scan($codebase, $codebase->file_storage_provider->create($path));

        return $codebase->scanner->takeQueue()[1];
    }

    /**
     * All the scan of the code and of the stubs leaves, populated
     *
     * @param class-string|null $plugin
     * @return array<string, array<string>>
     */
    private function getScannedCodebase(
        string $php_version,
        string $code,
        bool $preload,
        bool $taint_analysis,
        bool $memoize,
        ?string $plugin,
    ): array {
        $this->tearDown();
        $this->setUp();
        self::assertInstanceOf(TestConfig::class, $this->testConfig);
        $this->testConfig->memoize_stub_scans = $memoize;
        $this->project_analyzer->setPhpVersion($php_version, 'tests');
        $codebase = $this->project_analyzer->getCodebase();

        if ($plugin !== null) {
            $codebase->config->eventDispatcher->registerClass($plugin);
        }
        if ($taint_analysis) {
            $this->project_analyzer->trackTaintedInputs();
            // registers the taint handlers of Psalm, as the taint tests do
            $codebase->config->initializePlugins($this->project_analyzer);
        }
        if ($preload) {
            $codebase->config->visitPreloadedStubFiles($codebase);
        }

        $this->addFile(self::$src_dir_path . 'somefile.php', $code);
        $codebase->addFilesToAnalyze([self::$src_dir_path . 'somefile.php' => self::$src_dir_path . 'somefile.php']);
        $codebase->scanFiles();
        $codebase->config->visitStubFiles($codebase);

        $scanner_data = $codebase->scanner->getThreadData();
        // looked up by the name of a class only, so in any order: the classes to scan deep, the file of each, those
        // scanned deep and the reflected ones
        foreach ([3, 5, 6, 8] as $part) {
            ksort($scanner_data[$part]);
        }

        return [
            'classes' => array_map(self::describe(...), ClassLikeStorageProvider::getAll()),
            'files' => array_map(self::describe(...), FileStorageProvider::getAll()),
            'functions' => array_map(self::describe(...), $codebase->functions->getAllStubbedFunctions()),
            'constants' => array_map(self::describe(...), $codebase->getAllStubbedConstants()),
            'deprecated constants' => array_map(self::describe(...), $codebase->getAllDeprecatedGlobalConstants()),
            'unresolved constants' => array_map(self::describe(...), $codebase->getAllUnresolvedGlobalConstants()),
            'names' => array_map(self::describe(...), $codebase->classlikes->getThreadData()),
            'scanner' => array_map(self::describe(...), $scanner_data),
            'waiting to be populated' => array_keys($codebase->classlike_storage_provider->getNew()),
        ];
    }

    /**
     * The value with, instead of its objects, their classes and properties: two storages may share an immutable
     * object or have one each
     */
    private static function describe(mixed $value): string
    {
        return serialize(self::expandObjects($value));
    }

    /**
     * @psalm-pure
     */
    private static function expandObjects(mixed $value): mixed
    {
        if (is_object($value)) {
            return [$value::class, self::expandObjects((array) $value)];
        }

        return is_array($value) ? array_map(self::expandObjects(...), $value) : $value;
    }
}

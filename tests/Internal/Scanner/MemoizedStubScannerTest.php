<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Scanner;

use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\Codebase\InternalCallMapHandler;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Tests\TestCase;
use Psalm\Tests\TestConfig;

use function array_keys;
use function array_map;
use function is_array;
use function is_object;
use function ksort;
use function serialize;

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
     * @return iterable<string, array{string, string, 2?: bool, 3?: bool}>
     */
    public static function providerCodebases(): iterable
    {
        yield 'noClass' => ['7.4', '<?php echo 1;'];
        yield 'preloadedStubs' => ['8.1', '<?php echo 1;', true];
        yield 'taintAnalysis' => ['8.0', '<?php throw new Exception("a");', false, true];
        yield 'reflectedClasses' => ['8.3', '<?php throw new LogicException((new DateTime())->format("c"));', true];
        yield 'extendedClasses' => ['8.4', self::NATIVE_CLASSES_OF_A_SNIPPET, true];
        yield 'newestVersion' => ['8.6', '<?php echo count(new ArrayObject());', true, true];
    }

    #[DataProvider('providerCodebases')]
    public function testAReusedScanGivesTheSameCodebase(
        string $php_version,
        string $code,
        bool $preload = false,
        bool $taint_analysis = false,
    ): void {
        $scanned = $this->getScannedCodebase($php_version, $code, $preload, $taint_analysis, false);
        $recorded = $this->getScannedCodebase($php_version, $code, $preload, $taint_analysis, true);

        $restored_scans = MemoizedStubScanner::$restored_scans;
        $restored = $this->getScannedCodebase($php_version, $code, $preload, $taint_analysis, true);
        self::assertGreaterThan($restored_scans, MemoizedStubScanner::$restored_scans);

        foreach ($scanned as $part => $expected) {
            self::assertSame($expected, $recorded[$part], $part);
            self::assertSame($expected, $restored[$part], $part);
        }
    }

    /**
     * All the scan of the code and of the stubs leaves, populated
     *
     * @return array<string, mixed>
     */
    private function getScannedCodebase(
        string $php_version,
        string $code,
        bool $preload,
        bool $taint_analysis,
        bool $memoize,
    ): array {
        $this->tearDown();
        $this->setUp();
        self::assertInstanceOf(TestConfig::class, $this->testConfig);
        $this->testConfig->memoize_stub_scans = $memoize;
        // the scan of a stub marks types the callmap keeps: start without those of the earlier scans
        $this->project_analyzer->setPhpVersion($php_version === '8.0' ? '8.1' : '8.0', 'tests');
        InternalCallMapHandler::getCallMap();
        $this->project_analyzer->setPhpVersion($php_version, 'tests');
        $codebase = $this->project_analyzer->getCodebase();

        if ($taint_analysis) {
            $this->project_analyzer->trackTaintedInputs();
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
            'deprecated constants' => $codebase->getAllDeprecatedGlobalConstants(),
            'unresolved constants' => array_map(self::describe(...), $codebase->getAllUnresolvedGlobalConstants()),
            'names' => $codebase->classlikes->getThreadData(),
            'scanner' => $scanner_data,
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

    private static function expandObjects(mixed $value): mixed
    {
        if (is_object($value)) {
            return [$value::class, self::expandObjects((array) $value)];
        }

        return is_array($value) ? array_map(self::expandObjects(...), $value) : $value;
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Fork;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

use function dirname;
use function extension_loaded;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_readable;
use function json_encode;
use function mkdir;
use function rmdir;
use function substr;
use function sys_get_temp_dir;
use function time;
use function touch;
use function trim;
use function uniqid;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use const PHP_OS_FAMILY;

final class PsalmRestarterTest extends TestCase
{
    private const REQUIRES_RESTART = '(fn(): bool => $this->requiresRestart(false))'
        . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\')) ? \'restart\' : \'no restart\'';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (!extension_loaded('Zend OPcache')) {
            $this->markTestSkipped('opcache is required to exercise the opcache settings check');
        }
    }

    /**
     * @psalm-pure
     * @return iterable<string,array{string,bool}>
     */
    public static function provideJitValues(): iterable
    {
        yield 'bare off' => ['off', false];
        yield 'quoted off' => ['"off"', false];
        yield 'quoted uppercase OFF' => ['"OFF"', false];
        yield 'disable' => ['disable', false];
        yield '0' => ['0', false];
        yield 'quoted no' => ['"no"', false];
        yield 'quoted false' => ['"false"', false];
        yield 'tracing' => ['tracing', true];
        yield 'function' => ['function', true];
    }

    #[DataProvider('provideJitValues')]
    public function testRequiresRestartOnlyWhenJitIsOn(string $jit, bool $expectedRestart): void
    {
        $this->assertSame(
            $expectedRestart ? 'restart' : 'no restart',
            self::runWithOpcacheSettings(['jit' => $jit], self::REQUIRES_RESTART),
        );
    }

    /**
     * @psalm-pure
     * @return iterable<string, array{array<string, string>, bool}>
     */
    public static function provideOpcacheSettings(): iterable
    {
        yield 'the settings of Psalm' => [[], false];
        yield 'a bigger interned strings buffer' => [['interned_strings_buffer' => '128'], false];
        yield 'a smaller interned strings buffer' => [['interned_strings_buffer' => '32'], true];
        yield 'fewer accelerated files' => [['max_accelerated_files' => '10000'], true];
        yield 'the default log verbosity level' => [['log_verbosity_level' => '1'], false];
        yield 'a log verbosity level above the default' => [['log_verbosity_level' => '2'], true];
        yield 'too little memory for a bigger interned strings buffer' => [
            ['interned_strings_buffer' => '300', 'memory_consumption' => '512'],
            true,
        ];
    }

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('provideOpcacheSettings')]
    public function testRequiresRestartOnlyForASettingPsalmCantRunWith(array $settings, bool $expectedRestart): void
    {
        $this->assertSame(
            $expectedRestart ? 'restart' : 'no restart',
            self::runWithOpcacheSettings($settings, self::REQUIRES_RESTART),
        );
    }

    public function testTheRestartOnlyChangesTheSettingsPsalmCantRunWith(): void
    {
        $settings_to_change = '(function (): array { $this->enableJit = true; return $this->getOpcacheSettingsToChange(); })'
            . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\'))';

        $this->assertSame(
            '{"enable_cli":1,"jit":1205,"jit_max_root_traces":100000}',
            self::runWithOpcacheSettings(
                [
                    'enable_cli' => '0',
                    'interned_strings_buffer' => '128',
                    'log_verbosity_level' => '1',
                    'jit' => 'off',
                    'jit_buffer_size' => '256M',
                    'jit_max_root_traces' => '1024',
                    'jit_max_side_traces' => '100000',
                    'jit_max_exit_counters' => '100000',
                    'jit_hot_loop' => '1',
                    'jit_hot_func' => '1',
                    'jit_hot_return' => '1',
                    'jit_hot_side_exit' => '1',
                    'jit_blacklist_root_trace' => '255',
                    'jit_blacklist_side_trace' => '255',
                ],
                'json_encode(' . $settings_to_change . ')',
            ),
        );
    }

    public function testTheRestartPassesEverySettingOfPsalmWithTheValuesThatAreFine(): void
    {
        $settings_to_pass = '(fn(): array => $this->getOpcacheSettingsToPass())'
            . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\'))';

        $this->assertSame(
            '{"enable":1,"enable_cli":1,"validate_timestamps":0,"file_update_protection":0,"max_accelerated_files":"1000000","interned_strings_buffer":"128","optimization_level":"0x7FFEBFFF","preload":"","log_verbosity_level":"1","save_comments":1,"restrict_api":"","jit":"off"}',
            self::runWithOpcacheSettings(
                [
                    'validate_timestamps' => '1',
                    'interned_strings_buffer' => '128',
                    'log_verbosity_level' => '1',
                ],
                'json_encode(' . $settings_to_pass . ')',
            ),
        );
    }

    public function testTheRestartedProcessUsesHugePages(): void
    {
        foreach (['/proc/sys/vm/nr_hugepages', '/proc/sys/vm/nr_overcommit_hugepages'] as $path) {
            if (PHP_OS_FAMILY !== 'Linux' || !is_readable($path) || trim((string) file_get_contents($path)) !== '0') {
                $this->markTestSkipped('Huge pages are only used on Linux without a hugetlb pool');
            }
        }

        $this->assertSame('"1"', self::getHugePagesVariableAfterRestart(false));
    }

    public function testTheRestartKeepsTheHugePagesSettingOfTheUser(): void
    {
        $this->assertSame('"0"', self::getHugePagesVariableAfterRestart('0'));
    }

    public function testTheRestartedProcessKeepsItsCompiledCodeInTheFileCacheDirectory(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('psalm (opcache); ', true);

        $this->assertSame(
            json_encode([$directory, '1']),
            self::getFileCacheSettingsAfterRestart($directory, []),
        );
        $this->assertDirectoryExists($directory);
        rmdir($directory);
    }

    public function testTheRestartedProcessRevalidatesTheFileCacheOfTheUser(): void
    {
        $this->assertSame(
            json_encode([sys_get_temp_dir(), '1']),
            self::getFileCacheSettingsAfterRestart(null, ['file_cache' => '"' . sys_get_temp_dir() . '"']),
        );
    }

    public function testTheRestartedProcessUsesNoFileCacheWithoutADirectory(): void
    {
        $this->assertSame(json_encode(['', '0']), self::getFileCacheSettingsAfterRestart(null, []));
    }

    public function testTheRestartedProcessUsesNoFileCacheInADirectoryItCantCreate(): void
    {
        $this->assertSame(json_encode(['', '0']), self::getFileCacheSettingsAfterRestart(__FILE__ . '/opcache', []));
    }

    public function testTheRestartedProcessRunsTheCompiledCodeOfAnEarlierRunUntilTheFileChanges(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('psalm-opcache-', true);
        mkdir($directory);
        $script = $directory . DIRECTORY_SEPARATOR . 'script.php';
        $file_cache = $directory . DIRECTORY_SEPARATOR . 'cache';

        try {
            $run = static function (string $code, int $modified) use ($script, $file_cache): string {
                file_put_contents($script, "<?php echo '$code';");
                touch($script, $modified);

                return self::runAfterRestart(
                    $file_cache,
                    [],
                    'require ' . var_export($script, true) . ';',
                );
            };
            $long_ago = time() - 3600;

            $this->assertSame('first', $run('first', $long_ago));
            // opcache only knows a change by its time
            $this->assertSame('first', $run('second', $long_ago));
            $this->assertCount(1, (array) glob($file_cache . '/*'));
            $this->assertSame('older', $run('older', $long_ago - 3600));
            $now = time();
            $this->assertSame('now', $run('now', $now));
            $this->assertSame('changed within the same second', $run('changed within the same second', $now));
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    public function testTheRestartedProcessOnWindowsOnlyUsesTheFileCache(): void
    {
        $this->skipUnlessOnWindows();

        $this->assertSame(
            json_encode([sys_get_temp_dir(), '1', 'psalm']),
            self::getWindowsSettingsAfterRestart(sys_get_temp_dir(), []),
        );
        $this->assertSame(
            json_encode([sys_get_temp_dir(), '1', 'psalm']),
            self::getWindowsSettingsAfterRestart(
                null,
                ['file_cache' => '"' . sys_get_temp_dir() . '"', 'cache_id' => 'user', 'file_cache_only' => '0'],
            ),
        );
    }

    /**
     * @return iterable<string, array{?string, array<string, string>, bool}>
     */
    public static function provideRestartsWithoutFileCacheOnWindows(): iterable
    {
        yield 'no directory' => [null, [], false];
        yield 'a directory Psalm can\'t create' => [__FILE__ . '\\opcache', [], false];
        yield 'JIT' => [sys_get_temp_dir(), [], true];
        yield 'JIT and a file cache of the user' => [null, ['file_cache' => '"' . sys_get_temp_dir() . '"'], true];
        yield 'a missing directory of the user' => [
            null,
            ['file_cache' => '"' . __DIR__ . '\\missing"'],
            false,
        ];
        yield 'a relative directory of the user' => [null, ['file_cache' => 'src'], false];
        yield 'a directory of the user without its drive' => [
            null,
            ['file_cache' => '"' . substr(__DIR__, 2) . '"'],
            false,
        ];
    }

    /**
     * @param array<string, string> $settings
     */
    #[DataProvider('provideRestartsWithoutFileCacheOnWindows')]
    public function testTheRestartedProcessOnWindowsHasItsOwnOpcacheWithoutAFileCache(
        ?string $directory,
        array $settings,
        bool $jit,
    ): void {
        $this->skipUnlessOnWindows();

        $first = self::getWindowsSettingsAfterRestart($directory, $settings, $jit);

        $this->assertStringStartsWith('["","0","psalm-', $first);
        $this->assertNotSame($first, self::getWindowsSettingsAfterRestart($directory, $settings, $jit));
    }

    /**
     * @psalm-pure
     * @return iterable<string, array{string, ?string, ?string, bool}>
     */
    public static function provideHugePagesSystems(): iterable
    {
        yield 'Linux without a hugetlb pool' => ['Linux', '0', '0', true];
        yield 'Linux with a hugetlb pool' => ['Linux', '64', '0', false];
        yield 'Linux with a hugetlb pool that grows on demand' => ['Linux', '0', '64', false];
        yield 'Linux with unreadable settings' => ['Linux', null, null, false];
        yield 'macOS' => ['Darwin', null, null, false];
        yield 'Windows' => ['Windows', null, null, false];
    }

    #[DataProvider('provideHugePagesSystems')]
    public function testHugePagesAreOnlyUsedOnLinuxWithoutAHugetlbPool(
        string $os_family,
        ?string $pool_size,
        ?string $pool_overcommit,
        bool $expected,
    ): void {
        $arguments = var_export($os_family, true) . ', ' . var_export($pool_size, true) . ', '
            . var_export($pool_overcommit, true);

        $this->assertSame(
            $expected ? 'true' : 'false',
            self::runWithOpcacheSettings(
                [],
                "json_encode((fn(): bool => self::canUseHugePages($arguments))"
                    . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\')))',
            ),
        );
    }

    public function testAKernelSettingOutsideOfOpenBasedirIsIgnored(): void
    {
        $this->assertSame(
            'null',
            self::runWithOpcacheSettings(
                [],
                '(function (): string {'
                    . ' \Psalm\Internal\ErrorHandler::install();'
                    . ' ini_set(\'open_basedir\', ' . var_export(dirname(__DIR__, 3), true) . ');'
                    . ' return json_encode(self::readKernelSetting(\'/proc/sys/vm/nr_hugepages\'));'
                    . ' })->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\'))',
            ),
        );
    }

    /**
     * @param string|false $value false removes the variable
     */
    private static function getHugePagesVariableAfterRestart(string|false $value): string
    {
        $command = '[PHP_BINARY, \'-r\', \'echo json_encode(getenv("USE_ZEND_ALLOC_HUGE_PAGES"));\']';

        return self::runWithOpcacheSettings(
            [],
            "(function (): void { \$this->restart($command); })"
                . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\'))',
            ['USE_ZEND_ALLOC_HUGE_PAGES' => $value],
        );
    }

    /**
     * @param array<string, string> $settings
     */
    private static function getFileCacheSettingsAfterRestart(?string $directory, array $settings): string
    {
        return self::runAfterRestart(
            $directory,
            $settings,
            'echo json_encode([ini_get("opcache.file_cache"), ini_get("opcache.validate_timestamps")]);',
        );
    }

    /**
     * @param array<string, string> $settings
     */
    private static function getWindowsSettingsAfterRestart(
        ?string $directory,
        array $settings,
        bool $jit = false,
    ): string {
        return self::runAfterRestart(
            $directory,
            $settings,
            'echo json_encode([ini_get("opcache.file_cache"), ini_get("opcache.file_cache_only"),'
                . ' ini_get("opcache.cache_id")]);',
            $jit,
        );
    }

    /**
     * Runs code in a process the restarter starts with the given file cache directory
     *
     * @param array<string, string> $settings
     */
    private static function runAfterRestart(
        ?string $directory,
        array $settings,
        string $code,
        bool $jit = false,
    ): string {
        // With opcache on, the process that restarts would run the restarter as an earlier test run cached it in the
        // file cache of the user, or stop with an error if it can't use that directory
        return self::runWithOpcacheSettings(
            $settings + ['enable_cli' => '0'],
            '(function (): void { $this->file_cache_directory = ' . var_export($directory, true) . ';'
                . ' $this->enableJit = ' . var_export($jit, true) . ';'
                . ' $this->restart([PHP_BINARY, \'-r\', ' . var_export($code, true) . ']); })'
                . '->call(new \Psalm\Internal\Fork\PsalmRestarter(\'PSALM\'))',
        );
    }

    private function skipUnlessOnWindows(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Only Windows processes share one opcache');
        }
    }

    /**
     * Prints an expression in a PHP process with Psalm's opcache settings, changed by the given ones
     *
     * @param array<string, string> $settings
     * @param array<string, string|false> $env
     */
    private static function runWithOpcacheSettings(array $settings, string $expression, array $env = []): string
    {
        $settings += [
            'enable' => '1',
            'enable_cli' => '1',
            'validate_timestamps' => '0',
            'file_update_protection' => '0',
            'max_accelerated_files' => '1000000',
            'interned_strings_buffer' => '64',
            'optimization_level' => '0x7FFEBFFF',
            'preload' => '',
            'log_verbosity_level' => '0',
            'save_comments' => '1',
            'restrict_api' => '',
            'memory_consumption' => '512',
            'jit' => 'off',
        ];

        $options = [];
        foreach ($settings as $name => $value) {
            $options[] = '-dopcache.' . $name . '=' . $value;
        }

        $autoload = var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true);
        $process = new Process([PHP_BINARY, ...$options, '-r', "require $autoload; echo $expression;"], null, $env);
        $process->mustRun();

        return trim($process->getOutput());
    }
}

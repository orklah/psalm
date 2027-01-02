<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Provider;

use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psalm\Internal\Provider\FakeFileProvider;
use Psalm\Internal\Provider\FileStorageProvider;

use function array_keys;
use function file_exists;
use function getcwd;

use const DIRECTORY_SEPARATOR;

final class FileStorageProviderTest extends TestCase
{
    /**
     * @psalm-capabilities write-globals
     */
    #[Override]
    protected function tearDown(): void
    {
        FileStorageProvider::deleteAll();
        FileStorageProvider::$case_sensitive_paths = null;
    }

    public function testTheErrorForAMissingStorageNamesThePathAsGiven(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Could not get file storage for /project/src/C3.php');

        (new FileStorageProvider())->get('/project/src/C3.php');
    }

    public function testPathsThatDifferOnlyInCaseAreTwoFilesWhereTheFileSystemTellsThemApart(): void
    {
        FileStorageProvider::$case_sensitive_paths = true;
        $provider = new FileStorageProvider();
        $lower = $provider->create('/src/release.php');

        self::assertFalse($provider->has('/src/Release.php'));
        self::assertNull($provider->find('/src/Release.php'));
        self::assertFalse($provider->isCached('/src/Release.php', new FakeFileProvider()));

        $upper = $provider->create('/src/Release.php');

        self::assertSame($lower, $provider->get('/src/release.php'));
        self::assertSame($upper, $provider->get('/src/Release.php'));
        self::assertSame(['/src/release.php', '/src/Release.php'], array_keys(FileStorageProvider::getAll()));
        self::assertSame(
            ['/src/release.php' => $lower, '/src/Release.php' => $upper],
            $provider->findByLowercasePath('/src/release.php'),
        );

        $provider->setHasVisitorIssues('/src/Release.php');

        self::assertFalse($lower->has_visitor_issues);
        self::assertTrue($upper->has_visitor_issues);

        $provider->orderScanned([], [], ['/src/Release.php' => '', '/src/release.php' => '']);

        self::assertSame(['/src/Release.php', '/src/release.php'], array_keys(FileStorageProvider::getAll()));

        $provider->remove('/src/Release.php');

        self::assertSame($lower, $provider->get('/src/release.php'));
        self::assertSame(['/src/release.php' => $lower], $provider->findByLowercasePath('/src/release.php'));
    }

    public function testPathsThatDifferOnlyInCaseAreOneFileWhereTheFileSystemIgnoresCase(): void
    {
        FileStorageProvider::$case_sensitive_paths = false;
        $provider = new FileStorageProvider();
        $storage = $provider->create('/src/Release.php');

        self::assertTrue($provider->has('/src/release.php'));
        self::assertSame($storage, $provider->get('/src/release.php'));
        self::assertSame($storage, $provider->find('/SRC/RELEASE.PHP'));
        self::assertSame(['/src/release.php' => $storage], $provider->findByLowercasePath('/src/release.php'));

        $provider->remove('/src/release.php');

        self::assertFalse($provider->has('/src/Release.php'));
    }

    #[DataProvider('providerKeys')]
    public function testKey(bool $case_sensitive_paths, string $expected): void
    {
        FileStorageProvider::$case_sensitive_paths = $case_sensitive_paths;

        self::assertSame($expected, FileStorageProvider::key('/src/Release.php'));
    }

    /**
     * @return iterable<string, array{bool, string}>
     * @psalm-pure
     */
    public static function providerKeys(): iterable
    {
        yield 'two files' => [true, '/src/Release.php'];
        yield 'one file' => [false, '/src/release.php'];
    }

    public function testTheFileSystemOfTheWorkingDirectoryIsAsked(): void
    {
        new FileStorageProvider();

        // the tests run from the root of the repository
        self::assertSame(
            !file_exists((string) getcwd() . DIRECTORY_SEPARATOR . 'COMPOSER.JSON'),
            FileStorageProvider::$case_sensitive_paths,
        );
    }
}

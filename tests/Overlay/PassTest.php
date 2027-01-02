<?php

declare(strict_types=1);

namespace Psalm\Tests\Overlay;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psalm\Internal\Overlay\Pass;
use Psalm\Internal\Overlay\ReferenceIndex;
use Psalm\Internal\Overlay\Strategy;
use Psalm\Internal\Provider\FileStorageProvider;

final class PassTest extends TestCase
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

    #[DataProvider('providerFileSystems')]
    public function testFilesIncludingAnOverlaidFileAreAffected(bool $case_sensitive_paths): void
    {
        FileStorageProvider::$case_sensitive_paths = $case_sensitive_paths;
        $provider = new FileStorageProvider();
        $provider->create('/src/Library.php');
        $provider->create('/src/other.php');
        $provider->create('/src/main.php')->required_file_paths = [
            FileStorageProvider::key('/src/Library.php') => '/src/Library.php',
        ];

        self::assertSame(
            ['/src/Library.php', '/src/main.php'],
            Pass::getAffectedFiles(
                Strategy::BODY,
                ['/src/Library.php'],
                [],
                new ReferenceIndex([], [], [], [], [], []),
                [
                    '/src/Library.php' => '/src/Library.php',
                    '/src/main.php' => '/src/main.php',
                    '/src/other.php' => '/src/other.php',
                ],
            ),
        );
    }

    /**
     * @return iterable<string, array{bool}>
     * @psalm-pure
     */
    public static function providerFileSystems(): iterable
    {
        yield 'telling apart the paths that differ only in case' => [true];
        yield 'ignoring case' => [false];
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Provider;

use Override;
use PhpParser\Error;
use PhpParser\Node\Stmt;
use Psalm\Internal\Provider\ParserCacheProvider;

use function str_ends_with;

/**
 * A parser cache of its own for each test, except for the stubs, which the tests share as with FakeParserCacheProvider
 */
final class SharedStubsParserCacheProvider extends ParserCacheProvider
{
    /**
     * @return array{list<Stmt>, list<Error>}|null
     */
    #[Override]
    public function loadStatementsFromCache(string $file_path, ?string $file_content_hash): ?array
    {
        return str_ends_with($file_path, '.phpstub')
            ? (new FakeParserCacheProvider())->loadStatementsFromCache($file_path, $file_content_hash)
            : parent::loadStatementsFromCache($file_path, $file_content_hash);
    }

    /**
     * @param list<Stmt> $stmts
     * @param list<Error> $parse_errors
     */
    #[Override]
    public function saveStatementsToCache(
        string $file_path,
        string $file_content_hash,
        array $stmts,
        array $parse_errors,
    ): void {
        if (str_ends_with($file_path, '.phpstub')) {
            (new FakeParserCacheProvider())->saveStatementsToCache(
                $file_path,
                $file_content_hash,
                $stmts,
                $parse_errors,
            );
        } else {
            parent::saveStatementsToCache($file_path, $file_content_hash, $stmts, $parse_errors);
        }
    }
}

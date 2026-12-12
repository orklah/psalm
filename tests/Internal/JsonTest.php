<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal;

use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\Analyzer\DataFlowNodeData;
use Psalm\Internal\Json\Json;
use Psalm\Tests\TestCase;

use function implode;
use function iterator_to_array;
use function str_replace;

final class JsonTest extends TestCase
{
    public function testConvertsInvalidUtf(): void
    {
        $invalidUtf = "\xd1"; // incomplete sequence like "ы"[0]
        $this->assertSame('{"data":"<Invalid UTF-8: 0xd1>"}', Json::encode(["data" => $invalidUtf]));
    }

    public function testConvertsInvalidUtfInTheTraceOfAnIssue(): void
    {
        $node = new DataFlowNodeData('$x', 1, 1, 'f.php', 'f.php', "echo \"\xd1\";", 0, 9, 0, 6, 9);
        $this->assertSame(
            '[{"label":"$x","line_from":1,"line_to":1,"file_name":"f.php","file_path":"f.php",'
                . '"snippet":"echo \\"<Invalid UTF-8: 0xd1>\\";","from":0,"to":9,"snippet_from":0,"column_from":6,'
                . '"column_to":9}]',
            Json::encode([$node]),
        );
    }

    /**
     * @param list<array<array-key, mixed>> $items
     */
    #[DataProvider('provideListsEncodedInParts')]
    public function testAListEncodedInPartsIsTheListEncoded(array $items, int $options): void
    {
        $this->assertSame(
            Json::encode(['list' => $items, 'after' => 1], $options),
            str_replace(
                '"LIST"',
                implode('', iterator_to_array(Json::encodeListParts($items, $options, 1), false)),
                Json::encode(['list' => 'LIST', 'after' => 1], $options),
            ),
        );
    }

    /**
     * @return iterable<string, array{list<array<array-key, mixed>>, int}>
     * @psalm-pure
     */
    public static function provideListsEncodedInParts(): iterable
    {
        $items = [['a' => 1, 'b' => ['c' => "line\nbreak", 'd' => []]], ['a' => 2, 'b' => null]];

        yield 'compact' => [$items, Json::DEFAULT];
        yield 'pretty' => [$items, Json::PRETTY];
        yield 'empty compact' => [[], Json::DEFAULT];
        yield 'empty pretty' => [[], Json::PRETTY];
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Type;

use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\Type\TypeKey;
use Psalm\Tests\TestCase;
use Psalm\Type;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

use function str_repeat;

final class TypeKeyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function providerDifferentTypes(): iterable
    {
        yield 'literals' => ['1', '2'];
        yield 'an int and a string' => ['1', '"1"'];
        yield 'a scalar and its refinement' => ['string', 'non-empty-string'];
        yield 'ranges' => ['int<0, 5>', 'int<0, 6>'];
        yield 'classes' => ['A', 'B'];
        yield 'static' => ['A', 'A&static'];
        yield 'intersections' => ['A&B', 'A&C'];
        yield 'type parameters' => ['A<int>', 'A<string>'];
        yield 'keys of shapes' => ['array{a: int}', 'array{b: int}'];
        yield 'optional items' => ['array{a: int}', 'array{a?: int}'];
        yield 'open shapes' => ['array{a: int}', 'array{a: int, ...}'];
        yield 'items of shapes' => ['array{a: array{b: 1}}', 'array{a: array{b: 2}}'];
        yield 'lists' => ['array<int, int>', 'list<int>'];
        yield 'signatures' => ['Closure(): int', 'Closure(): string'];
        yield 'long literals' => ['"' . str_repeat('a', 90) . '"', '"' . str_repeat('a', 89) . 'b"'];
    }

    #[DataProvider('providerDifferentTypes')]
    public function testDifferentTypesHaveDifferentKeys(string $a, string $b): void
    {
        $key = TypeKey::ofUnion(Type::parseString($a));

        $this->assertNotSame(TypeKey::NONE, $key);
        $this->assertSame($key, TypeKey::ofUnion(Type::parseString($a)));
        $this->assertNotSame($key, TypeKey::ofUnion(Type::parseString($b)));
    }

    public function testTheKeyTellsWhereATypeComesFrom(): void
    {
        $this->assertNotSame(
            TypeKey::ofUnion(Type::parseString('A')),
            TypeKey::ofUnion(new Union([new TNamedObject('A', from_docblock: true)])),
        );
    }

    public function testTheKeyOfATypeWhosePartsHoldDataFlowSaysSo(): void
    {
        $item = Type::getInt()->setParentNodes([DataFlowNode::getForUnknownOrigin()]);

        $this->assertSame('~', TypeKey::ofUnion(new Union([TKeyedArray::make(['a' => $item])]))[0]);
        $this->assertNotSame('~', TypeKey::ofUnion($item)[0]);
    }

    public function testTypesAreEqualWhetherTheirKeysWereComputedOrNot(): void
    {
        $a = Type::parseString('"a"');
        $b = Type::parseString('"a"');
        TypeKey::ofUnion($a);

        $this->assertTrue(TypeKey::areEqual([$a], [$b]));
        $this->assertFalse(TypeKey::areEqual([$a], [Type::parseString('"b"')]));
    }
}

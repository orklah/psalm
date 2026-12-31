<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Type;

use Override;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\Type\Comparator\TypeComparisonResult;
use Psalm\Internal\Type\Comparator\UnionTypeComparator;
use Psalm\Internal\Type\TypeCombiner;
use Psalm\Internal\Type\TypeExpander;
use Psalm\Internal\Type\TypeTable;
use Psalm\Tests\TestCase;
use Psalm\Type;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Atomic\TTypeVariable;
use Psalm\Type\Union;

use function serialize;
use function unserialize;

final class TypeTableTest extends TestCase
{
    #[Override]
    public function setUp(): void
    {
        parent::setUp();

        TypeTable::$is_ready = true;
    }

    public function testEqualTypesHaveOneNumber(): void
    {
        self::assertSame(
            TypeTable::ofUnion(Type::parseString('array{a: int, b?: list<Foo&Bar>}|null')),
            TypeTable::ofUnion(Type::parseString('array{a: int, b?: list<Foo&Bar>}|null')),
        );
    }

    public function testDifferentTypesHaveDifferentNumbers(): void
    {
        $types = [
            Type::getInt(),
            Type::getInt()->setPossiblyUndefined(true),
            Type::getInt()->setProperties(['int_mask_bits' => 3]),
            Type::getInt()->setProperties(['initialized_class' => 'A']),
            new Union([new TInt(true)]),
            new Union([new TInt(), new TString()]),
            new Union([new TString(), new TInt()]),
            new Union([new TLiteralInt(1)]),
            new Union([TLiteralString::make('1')]),
            new Union([new TNamedObject('A')]),
            new Union([new TNamedObject('A', true)]),
            Type::parseString('B<int>'),
            Type::parseString('B<covariant int>'),
            Type::parseString('B<*>'),
            Type::parseString('array{1: int}'),
            Type::parseString('array{1?: int}'),
            Type::parseString('array{1: int, ...}'),
            Type::parseString('list{int, int}'),
            Type::parseString('array{0: int, 1: int}'),
        ];
        $numbers = [];

        foreach ($types as $type) {
            $number = TypeTable::ofUnion($type);
            self::assertGreaterThan(0, $number);
            self::assertArrayNotHasKey($number, $numbers, $type->getId());
            $numbers[$number] = true;
        }
    }

    public function testNodesOfAUnionDoNotChangeItsNumberButThoseInsideItDo(): void
    {
        $node = DataFlowNode::getForPropertyFetch('A::$b');
        $int = Type::getInt();
        $number = TypeTable::ofUnion($int);
        $int_with_node = $int->setParentNodes([$node]);

        self::assertSame($number, $int_with_node->type_number);
        self::assertSame($number, TypeTable::ofUnion(Type::getInt()->setParentNodes([$node])));
        self::assertNotSame(
            TypeTable::ofUnion(new Union([TKeyedArray::make(['a' => $int])])),
            TypeTable::ofUnion(new Union([TKeyedArray::make(['a' => $int_with_node])])),
        );
    }

    public function testChangedCopiesAreNumberedAgain(): void
    {
        $int = Type::getInt();
        $number = TypeTable::ofUnion($int);
        $atomic = new TNamedObject('A');
        $atomic_number = TypeTable::ofAtomic($atomic);

        self::assertNotSame($number, TypeTable::ofUnion($int->setPossiblyUndefined(true)));
        self::assertNotSame($number, TypeTable::ofUnion($int->setFromDocblock()));
        self::assertNotSame($number, TypeTable::ofUnion($int->setParentNodes(
            [DataFlowNode::getForPropertyFetch('A::$b')],
            true,
        )));
        self::assertNotSame($atomic_number, TypeTable::ofAtomic($atomic->setFromDocblock(true)));
        self::assertNotSame($atomic_number, TypeTable::ofAtomic($atomic->setIsStatic(true)));
    }

    public function testTypeVariablesHaveNoNumber(): void
    {
        $type = new Union([TKeyedArray::make(['a' => new Union([new TTypeVariable('`_0')])])]);

        self::assertSame(TypeTable::NONE, TypeTable::ofUnion($type));
        self::assertSame(TypeTable::NONE, $type->type_number);
    }

    public function testNumbersAreNotSerialized(): void
    {
        $int = Type::getInt();
        TypeTable::ofUnion($int);
        $copy = unserialize(serialize($int));

        self::assertInstanceOf(Union::class, $copy);
        self::assertSame(0, $copy->type_number);
        self::assertSame(0, $copy->getSingleAtomic()->type_number);
    }

    public function testCombinationsGiveTheNodesOfTheTypesCombined(): void
    {
        $codebase = $this->project_analyzer->getCodebase();
        $a = DataFlowNode::getForPropertyFetch('A::$a');
        $b = DataFlowNode::getForPropertyFetch('A::$b');

        $first = Type::combineUnionTypes(Type::getInt()->setParentNodes([$a]), Type::getString(), $codebase);
        $second = Type::combineUnionTypes(Type::getInt(), Type::getString()->setParentNodes([$b]), $codebase);
        $third = Type::combineUnionTypes(Type::getInt(), Type::getString(), $codebase);

        self::assertSame(['A::$a' => $a], $first->parent_nodes);
        self::assertSame(['A::$b' => $b], $second->parent_nodes);
        self::assertSame([], $third->parent_nodes);
        self::assertSame($third, Type::combineUnionTypes(Type::getInt(), Type::getString(), $codebase));
        self::assertSame('int|string', $third->getId());
    }

    public function testFlagsOfACombinationDoNotReachTheOnesOfItsAtomicTypes(): void
    {
        $combined = TypeCombiner::combine([new TInt(), new TString()]);
        $undefined = Type::combineUnionTypes(Type::getInt()->setPossiblyUndefined(true), Type::getString());

        self::assertTrue(($undefined->flags & Union::POSSIBLY_UNDEFINED) !== 0);
        self::assertSame($combined, TypeCombiner::combine([new TInt(), new TString()]));
        self::assertTrue(($combined->flags & Union::POSSIBLY_UNDEFINED) === 0);
    }

    public function testComparisonsGiveTheSameResultAgain(): void
    {
        $codebase = $this->project_analyzer->getCodebase();

        for ($i = 0; $i < 2; $i++) {
            $result = new TypeComparisonResult();
            self::assertFalse(UnionTypeComparator::isContainedBy(
                $codebase,
                Type::getMixed(),
                Type::getInt(),
                false,
                false,
                $result,
            ));
            self::assertTrue($result->type_coerced);
            self::assertTrue($result->type_coerced_from_mixed);
            self::assertFalse(UnionTypeComparator::isContainedBy($codebase, Type::getMixed(), Type::getInt()));
        }
    }

    public function testExpansionsKeepTheNodesAndDependOnTheClass(): void
    {
        $codebase = $this->project_analyzer->getCodebase();
        $node = DataFlowNode::getForPropertyFetch('A::$a');
        $static = new Union([new TNamedObject('static', true)]);

        $a = TypeExpander::expandUnion($codebase, $static->setParentNodes([$node]), 'A', 'A', null);
        $b = TypeExpander::expandUnion($codebase, $static, 'B', 'B', null);
        $a_again = TypeExpander::expandUnion($codebase, $static, 'A', 'A', null);

        self::assertSame(['A::$a' => $node], $a->parent_nodes);
        self::assertSame([], $a_again->parent_nodes);
        self::assertSame($a->getId(), $a_again->getId());
        self::assertNotSame($a->getId(), $b->getId());
    }
}

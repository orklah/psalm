<?php

declare(strict_types=1);

namespace Psalm\Tests;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psalm\CodeLocation;
use Psalm\CodeLocation\Raw;
use Psalm\Type;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\MutableUnion;
use Psalm\Type\Union;

use function array_keys;

/**
 * Plugins read and write properties that are now packed
 */
final class FormerPropertiesTest extends BaseTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function providerFlags(): iterable
    {
        foreach (array_keys(Union::FLAGS) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('providerFlags')]
    public function testFlagsAreReadAndWrittenByTheirNames(string $name): void
    {
        $union = new Union([new TInt()]);
        $default = (Union::DEFAULT_FLAGS & Union::FLAGS[$name]) !== 0;
        self::assertSame($default, $union->{$name});
        self::assertTrue(isset($union->{$name}));
        self::assertSame(!$default, $union->setProperties([$name => !$default])->{$name});

        $builder = $union->getBuilder();
        $builder->{$name} = !$default;
        self::assertInstanceOf(MutableUnion::class, $builder);
        self::assertSame(!$default, $builder->{$name});
        self::assertSame(Union::DEFAULT_FLAGS ^ Union::FLAGS[$name], $builder->flags);
    }

    public function testFlagsOfARecursiveUnionAreReadWithoutUnfoldingIt(): void
    {
        $union = Union::makeRecursive(
            [new Type\Atomic\TTypeAlias('A', 'Tree'), new TInt()],
            ['possibly_undefined' => true],
        );

        self::assertTrue($union->possibly_undefined);
        self::assertFalse($union->from_calculation);
        self::assertTrue(isset($union->from_calculation));
    }

    public function testAnUnknownPropertyIsAnError(): void
    {
        $union = Type::getInt();
        self::assertFalse(isset($union->{'from_nowhere'}));

        $this->expectException(LogicException::class);
        $union->{'from_nowhere'};
    }

    public function testPackedValuesOfALocationAreReadByTheirNames(): void
    {
        $location = new Raw("<?php\n\necho 1;\n", '/a.php', 'a.php', 7, 13);

        self::assertSame(3, $location->raw_line_number);
        self::assertTrue(isset($location->raw_line_number));
        self::assertNull($location->previous_location);
        self::assertFalse(isset($location->previous_location));
        self::assertFalse(isset($location->{'from_nowhere'}));

        $this->expectException(LogicException::class);
        $location->{'from_nowhere'};
    }

    public function testASubclassWithItsOwnConstructorSetsPackedValuesByTheirNames(): void
    {
        $previous = new Raw("<?php\n\necho 1;\n", '/a.php', 'a.php', 7, 13);
        $location = new class ($previous) extends CodeLocation {
            public function __construct(CodeLocation $previous)
            {
                $this->file_path = '/b.php';
                $this->file_name = 'b.php';
                $this->single_line = true;
                $this->docblock_line_number = 12;
                $this->raw_line_number = 9;
                $this->previous_location = $previous;
            }

            /** @return array{bool, ?int} */
            public function getFormerlyProtected(): array
            {
                return [$this->single_line, $this->docblock_line_number];
            }
        };

        self::assertSame(9, $location->raw_line_number);
        self::assertSame(12, $location->getLineNumber());
        self::assertSame($previous, $location->previous_location);
        self::assertSame([true, 12], $location->getFormerlyProtected());

        $location->raw_line_number = -1;
        self::assertSame(-1, $location->getRawLineNumber());
        self::assertSame([true, 12], $location->getFormerlyProtected());

        $this->expectException(LogicException::class);
        $location->{'from_nowhere'} = 1;
    }
}

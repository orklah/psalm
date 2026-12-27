<?php

declare(strict_types=1);

namespace Psalm\Internal\Type\TypeAlias;

use Psalm\Internal\Type\TypeAlias;
use Psalm\Storage\UnserializeMemoryUsageSuppressionTrait;
use Psalm\Type\Atomic;

/**
 * @internal
 * @psalm-immutable
 */
final class ClassTypeAlias implements TypeAlias
{
    use UnserializeMemoryUsageSuppressionTrait;

    /**
     * @param list<Atomic> $replacement_atomic_types
     * @param ?int $int_mask_bits the bits of an `int-mask<...>` of literals, which the replacement types no longer show
     *                            (see Union::$int_mask_bits)
     * @param bool $is_import whether the class imports the alias, which the class that imports it from there can use
     * @psalm-mutation-free
     */
    public function __construct(
        public array $replacement_atomic_types,
        public ?int $int_mask_bits = null,
        public bool $is_import = false,
    ) {
    }
}

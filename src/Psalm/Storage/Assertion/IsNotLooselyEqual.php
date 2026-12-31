<?php

declare(strict_types=1);

namespace Psalm\Storage\Assertion;

use Override;
use Psalm\Storage\Assertion;
use Psalm\Storage\UnserializeMemoryUsageSuppressionTrait;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TEnumCase;
use Psalm\Type\Atomic\TLiteralFloat;
use Psalm\Type\Atomic\TLiteralInt;
use Psalm\Type\Atomic\TLiteralString;

/**
 * @psalm-immutable
 * @api
 */
final class IsNotLooselyEqual extends Assertion
{
    use UnserializeMemoryUsageSuppressionTrait;
    /**
     * @param ?string $comparand what the value is compared with, when its type has more than one value
     * @param bool $is_negatable false for an equality assertion of a docblock (`=5`), which doesn't say anything where
     *  the condition is false
     */
    public function __construct(
        public readonly Atomic $type,
        public readonly ?string $comparand = null,
        public readonly bool $is_negatable = true,
    ) {
    }

    /**
     * Whether it only says that the value is not a given one: it tells nothing of a `mixed`
     *
     * @internal
     * @psalm-mutation-free
     */
    public function isAboutALiteral(): bool
    {
        return $this->type instanceof TLiteralString
            || $this->type instanceof TLiteralInt
            || $this->type instanceof TLiteralFloat
            || $this->type instanceof TEnumCase;
    }

    /**
     * @psalm-pure
     */
    #[Override]
    public function isNegation(): bool
    {
        return true;
    }

    #[Override]
    public function getNegation(): Assertion
    {
        return $this->is_negatable ? new IsLooselyEqual($this->type, $this->comparand) : new Any();
    }

    /**
     * @psalm-pure
     */
    #[Override]
    public function hasEquality(): bool
    {
        return true;
    }

    public function __toString(): string
    {
        return '!~' . IsType::getTypeKey($this->type)
            . ($this->comparand === null ? '' : '@' . $this->comparand)
            . ($this->is_negatable ? '' : ' (one way)');
    }

    #[Override]
    public function getAtomicType(): Atomic
    {
        return $this->type;
    }

    #[Override]
    public function setAtomicType(Atomic $type): static
    {
        return new self($type, $this->comparand, $this->is_negatable);
    }

    #[Override]
    public function isNegationOf(Assertion $assertion): bool
    {
        return $assertion instanceof IsLooselyEqual
            && IsType::getTypeKey($this->type) === IsType::getTypeKey($assertion->type)
            && $this->comparand === $assertion->comparand;
    }
}

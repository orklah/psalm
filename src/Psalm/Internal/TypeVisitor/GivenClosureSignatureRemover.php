<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

/**
 * Replaces the closures of the given ids by a `Closure` without signature
 *
 * @internal
 */
final class GivenClosureSignatureRemover extends MutableTypeVisitor
{
    /**
     * @param array<string, true> $closure_ids
     * @psalm-mutation-free
     */
    public function __construct(private readonly array $closure_ids)
    {
    }

    /**
     * @psalm-capabilities write-refs
     */
    #[Override]
    protected function enterNode(TypeNode &$type): ?int
    {
        if (!$type instanceof Union) {
            return null;
        }

        $atomic_types = $type->getAtomicTypes();
        $removed_signature = false;

        foreach ($atomic_types as $key => $atomic_type) {
            if ($atomic_type instanceof TClosure && isset($this->closure_ids[$atomic_type->getId()])) {
                unset($atomic_types[$key]);
                $removed_signature = true;
            }
        }

        if ($removed_signature) {
            $closure = new TClosure();
            $atomic_types[$closure->getKey()] = $closure;
            $type = $type->setTypes($atomic_types);
        }

        return null;
    }
}

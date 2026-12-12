<?php

declare(strict_types=1);

namespace Psalm\Tests\Cache;

/**
 * A class whose subclasses have a private property they can't see
 *
 * @psalm-immutable
 */
class ParserCacheNodesParent
{
    private int $hidden = 1;

    public function getHidden(): int
    {
        return $this->hidden;
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Issue;

use Psalm\CodeLocation;

/**
 * @api
 * @psalm-mutable
 */
interface MixedIssue
{
    public function getMixedOriginMessage(): string;

    public function getOriginalLocation(): ?CodeLocation;
}

<?php

declare(strict_types=1);

namespace Psalm\Plugin\EventHandler;

use Psalm\Plugin\EventHandler\Event\AfterClassLikeExistenceCheckEvent;

/**
 * @api
 * @psalm-mutable
 */
interface AfterClassLikeExistenceCheckInterface
{
    public static function afterClassLikeExistenceCheck(AfterClassLikeExistenceCheckEvent $event): void;
}

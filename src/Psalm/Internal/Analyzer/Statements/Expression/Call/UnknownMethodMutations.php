<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Statements\Expression\Call;

use Psalm\Context;
use Psalm\Storage\Capabilities;

/**
 * @psalm-import-type CapabilitySet from Capabilities
 * @internal
 */
final class UnknownMethodMutations
{
    /**
     * Forgets what a method whose name isn't known (`$object->$name()`, `self::$name()`) may write: the properties of
     * the object it runs on and the static properties
     *
     * @param CapabilitySet $capabilities those of the method
     * @param ?string $object_var_id the object it runs on, null when it has none or one nothing is known of
     */
    public static function forget(Context $context, int $capabilities, ?string $object_var_id): void
    {
        if ($object_var_id === null) {
            $capabilities &= Capabilities::WRITE_GLOBALS;
        }

        // a property the constructor initialised stays initialised
        $context->removeMutableObjectVars(
            $context->collect_initializations,
            $capabilities,
            object_var_id: $object_var_id,
        );
    }
}

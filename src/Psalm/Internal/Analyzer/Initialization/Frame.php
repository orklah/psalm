<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Initialization;

/**
 * The run of a method by ConstructorInterpreter
 *
 * @internal
 * @psalm-import-type State from ConstructorInterpreter
 */
final class Frame
{
    /** @var State|null */
    public ?array $returns = null;

    /** @var State|null */
    public ?array $breaks = null;

    /** @var State|null */
    public ?array $continues = null;

    public bool $is_closure = false;

    /** Whether the complete pass reports the properties that the code reads before they are set */
    public bool $is_constructor;

    public bool $has_read_unset = false;

    /**
     * @param string $self the class the method appears in
     * @param string $code_class the class or the trait whose code has the method
     * @param string $method_name as its code writes it
     */
    public function __construct(
        public readonly string $self,
        public readonly string $code_class,
        public readonly bool $is_trait,
        public readonly string $method_name,
        public readonly string $id,
        public readonly int $depth = 0,
    ) {
        $this->is_constructor = $method_name === '__construct';
    }

    public function forClosure(): self
    {
        $frame = new self($this->self, $this->code_class, $this->is_trait, '', $this->id, $this->depth);
        $frame->is_closure = true;

        return $frame;
    }
}

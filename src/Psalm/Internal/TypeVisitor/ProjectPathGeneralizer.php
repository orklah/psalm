<?php

declare(strict_types=1);

namespace Psalm\Internal\TypeVisitor;

use Override;
use Psalm\Codebase;
use Psalm\Internal\Type\TypeCombiner;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNonFalsyString;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

use function is_string;
use function rtrim;
use function str_contains;
use function str_replace;

/**
 * Replaces the literal strings that hold the path of a directory of the project by `non-falsy-string`: `__DIR__` and
 * `__FILE__` have another value on another machine
 *
 * @internal
 */
final class ProjectPathGeneralizer extends MutableTypeVisitor
{
    /** @var list<non-empty-string> each with `/` as its separator, and without one at its end */
    private readonly array $project_paths;

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        private readonly Codebase $codebase,
    ) {
        $project_paths = [];

        foreach ([$codebase->config->base_dir, ...$codebase->config->getProjectDirectories()] as $path) {
            $path = rtrim(str_replace('\\', '/', $path), '/');

            // every path holds the root of the file system
            if ($path !== '') {
                $project_paths[] = $path;
            }
        }

        $this->project_paths = $project_paths;
    }

    /**
     * @psalm-capabilities read-props|write-this-props|write-refs
     */
    #[Override]
    protected function enterNode(TypeNode &$type): ?int
    {
        if (!$type instanceof Union) {
            return null;
        }

        $atomic_types = [];
        $has_project_path = false;

        foreach ($type->getAtomicTypes() as $atomic_type) {
            $generalized_type = match (true) {
                $atomic_type instanceof TLiteralString && $this->holdsProjectPath($atomic_type->value)
                    => new TNonFalsyString(),
                $atomic_type instanceof TKeyedArray && $this->hasProjectPathKey($atomic_type)
                    => $atomic_type->getGenericArrayType(),
                default => $atomic_type,
            };

            $has_project_path = $has_project_path || $generalized_type !== $atomic_type;
            $atomic_types[] = $generalized_type;
        }

        if ($has_project_path) {
            $type = TypeCombiner::combine($atomic_types, $this->codebase)
                ->setProperties(['possibly_undefined' => $type->possibly_undefined]);
        }

        return null;
    }

    /**
     * @psalm-mutation-free
     */
    private function hasProjectPathKey(TKeyedArray $keyed_array): bool
    {
        foreach ($keyed_array->properties as $key => $_) {
            if (is_string($key) && $this->holdsProjectPath($key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @psalm-mutation-free
     */
    private function holdsProjectPath(string $value): bool
    {
        $value = str_replace('\\', '/', $value);

        foreach ($this->project_paths as $project_path) {
            if (str_contains($value, $project_path)) {
                return true;
            }
        }

        return false;
    }
}

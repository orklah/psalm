<?php

declare(strict_types=1);

namespace Psalm\Internal\Analyzer\Initialization;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use UnexpectedValueException;

use function is_array;

/**
 * @internal
 */
final class ClassLikeNodes
{
    /** The code of a class or a trait, the declaration its storage describes */
    public static function find(Codebase $codebase, string $class_name): ?ClassLike
    {
        $storage = $codebase->classlike_storage_provider->get($class_name);

        if ($storage->is_trait) {
            try {
                return $codebase->classlikes->getTraitNode($class_name);
            } catch (UnexpectedValueException) {
                return null;
            }
        }

        if ($storage->stmt_location === null) {
            return null;
        }

        return self::findIn(
            ProjectAnalyzer::getInstance()->getStatementsForMutations($storage->stmt_location->file_path),
            $storage->stmt_location->raw_file_start,
        );
    }

    /** @param array<mixed> $nodes */
    private static function findIn(array $nodes, int $start): ?ClassLike
    {
        foreach ($nodes as $node) {
            if ($node instanceof ClassLike) {
                if ($node->getStartFilePos() === $start) {
                    return $node;
                }

                continue;
            }

            if (!$node instanceof Node
                || $node->getStartFilePos() > $start
                || $node->getEndFilePos() < $start
            ) {
                continue;
            }

            foreach ($node->getSubNodeNames() as $name) {
                /** @psalm-suppress MixedAssignment */
                $sub_nodes = $node->$name;

                if (is_array($sub_nodes)) {
                    $found = self::findIn($sub_nodes, $start);
                } elseif ($sub_nodes instanceof Node) {
                    $found = self::findIn([$sub_nodes], $start);
                } else {
                    continue;
                }

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}

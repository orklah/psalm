<?php

use Psalm\Plugin\EventHandler\AfterAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterAnalysisEvent;

/** Counts the storages still alive after the analysis, and of each property how many hold something else than its default. */
final class StorageStats implements AfterAnalysisInterface
{
    public static function afterAnalysis(AfterAnalysisEvent $event): void
    {
        $codebase = $event->getCodebase();
        $seen = [];
        $live = [];
        $set = [];
        $signatures = [];
        $defaults = [];
        $stack = [$codebase];

        while ($stack !== []) {
            $value = array_pop($stack);
            if (is_array($value)) {
                foreach ($value as $item) {
                    if (is_array($item) || is_object($item)) {
                        $stack[] = $item;
                    }
                }
                continue;
            }

            $id = spl_object_id($value);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            if ($value instanceof Closure || $value instanceof Psalm\Type\Union || $value instanceof Psalm\CodeLocation
                || $value instanceof Psalm\Internal\Codebase\TaintFlowGraph || $value instanceof UnitEnum
                || $value instanceof PhpParser\Node
            ) {
                continue;
            }

            $class = $value::class;
            $properties = (array) $value;

            if (str_starts_with($class, 'Psalm\\Storage\\') && !str_contains($class, 'Assertion')) {
                $live[$class] = ($live[$class] ?? 0) + 1;
                $defaults[$class] ??= (new ReflectionClass($class))->getDefaultProperties();
                $non_default = [];
                foreach ($properties as $name => $property) {
                    if (!array_key_exists($name, $defaults[$class]) || $defaults[$class][$name] !== $property) {
                        $set[$class][$name] = ($set[$class][$name] ?? 0) + 1;
                        $non_default[] = $name;
                    }
                }
                if ($value instanceof Psalm\Storage\FunctionLikeStorage || $value instanceof Psalm\Storage\FunctionLikeParameter) {
                    $signature = implode(',', $non_default);
                    $signatures[$class][$signature] = ($signatures[$class][$signature] ?? 0) + 1;
                }
            }

            foreach ($properties as $item) {
                if (is_array($item) || is_object($item)) {
                    $stack[] = $item;
                }
            }
        }

        file_put_contents((string) getenv('STORAGE_STATS'), json_encode(['live' => $live, 'set' => $set, 'signatures' => $signatures]));
    }
}

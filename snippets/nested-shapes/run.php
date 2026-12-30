<?php
// Writes psalm.xml with the given maxDisjointShapes; with a budget, patches TypeCombiner to combine shapes that hold
// more shapes in all, nested ones included, than the budget.
[, $psalm, $max, $budget] = $argv;
file_put_contents(__DIR__ . '/case/psalm.xml', '<?xml version="1.0"?>
<psalm errorLevel="1" runTaintAnalysis="false" findUnusedCode="false" maxDisjointShapes="' . $max . '"
    xmlns="https://getpsalm.org/schema/config"><projectFiles><file name="a.php"/></projectFiles></psalm>
');
if ($budget === '0') { exit; }
$file = $psalm . '/src/Psalm/Internal/Type/TypeCombiner.php';
$code = file_get_contents($file);
$from = "        if (count(\$shapes) > Config::getInstance()->max_disjoint_shapes) {\n";
if (substr_count($code, $from) !== 1) { fwrite(STDERR, "no match\n"); exit(1); }
$code = str_replace($from, "        if (count(\$shapes) > Config::getInstance()->max_disjoint_shapes\n"
    . "            || (count(\$shapes) > 1 && self::countShapes(\$shapes, $budget) > $budget)\n        ) {\n", $code);
$anchor = "    /**\n     * Writes an item under a key that each disjoint shape of an array has.";
if (substr_count($code, $anchor) !== 1) { fwrite(STDERR, "no anchor\n"); exit(1); }
$code = str_replace($anchor, <<<'P'
    /** @param list<TKeyedArray> $shapes */
    private static function countShapes(array $shapes, int $budget): int
    {
        $count = count($shapes);
        foreach ($shapes as $shape) {
            foreach ($shape->properties as $property) {
                foreach ($property->getAtomicTypes() as $atomic) {
                    if ($atomic instanceof TKeyedArray) {
                        $nested = $atomic->getDisjointShapes();
                        $count += self::countShapes($nested, $budget - $count) - (count($nested) === 1 ? 1 : 0);
                        if ($count > $budget) {
                            return $count;
                        }
                    }
                }
            }
        }

        return $count;
    }


P . $anchor, $code);
file_put_contents($file, $code);

<?php
$M='\Psalm\MemoStats';
file_put_contents(__DIR__.'/stats-edits.json', json_encode([
["src/Psalm/Internal/Type/TypeCombiner.php","            return self::\$combinations[\$key][0];","            $M::hit('combine hit'); return self::\$combinations[\$key][0];"],
["src/Psalm/Internal/Type/TypeCombiner.php","        \$combined = self::combineAnew(\n","        \$memo_start = hrtime(true); \$combined = self::combineAnew(\n"],
["src/Psalm/Internal/Type/TypeCombiner.php","        if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;","        $M::time('combine miss', \$memo_start); if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;"],
["src/Psalm/Internal/Type/TypeCombiner.php","        if (count(self::\$combinations) >= self::MAX_COMBINATIONS) {","        $M::hit('combine stored'); if (count(self::\$combinations) >= self::MAX_COMBINATIONS) { $M::hit('combine reset');"],
], JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));

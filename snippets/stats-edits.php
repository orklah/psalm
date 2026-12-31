<?php
$M='\Psalm\MemoStats'; $C="src/Psalm/Internal/Type/TypeCombiner.php"; $E="src/Psalm/Internal/Type/TypeExpander.php";
file_put_contents(__DIR__.'/stats-edits.json', json_encode([
[$C,"            return self::\$combinations[\$key][0];","            $M::hit('combine hit'); return self::\$combinations[\$key][0];"],
[$C,"        \$combined = self::combineAnew(\n","        \$memo_start = hrtime(true); \$combined = self::combineAnew(\n"],
[$C,"        if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;","        $M::time('combine miss', \$memo_start); if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;"],
[$C,"        if (count(self::\$combinations) >= self::MAX_COMBINATIONS) {","        $M::hit('combine stored'); if (count(self::\$combinations) >= self::MAX_COMBINATIONS) { $M::hit('combine reset');"],
[$E,"            return self::\$expanded[\$id][\$context_key][1];","            $M::hit('expand hit'); return self::\$expanded[\$id][\$context_key][1];"],
[$E,"        \$expanded = \$this->expandAnew(\$return_type);","        $M::hit('expand miss'); \$expanded = \$this->expandAnew(\$return_type);"],
[$E,"            return \$this->expandAnew(\$return_type);","            $M::hit('expand skipped'); return \$this->expandAnew(\$return_type);"],
[$E,"            if (count(self::\$expanded) >= self::MAX_EXPANDED) {","            $M::hit('expand stored'); if (count(self::\$expanded) >= self::MAX_EXPANDED) { $M::hit('expand reset');"],
], JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));

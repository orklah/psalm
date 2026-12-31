<?php
$M='\Psalm\MemoStats'; $C="src/Psalm/Internal/Type/TypeCombiner.php"; $E="src/Psalm/Internal/Type/TypeExpander.php";
$I="src/Psalm/Internal/Analyzer/Statements/Block/IfConditionalAnalyzer.php";
$a1="        if (ExpressionAnalyzer::analyze(\n            \$statements_analyzer,\n            \$externally_applied_if_cond_expr,\n            \$outer_context,\n        ) === false) {\n            throw new ScopeAnalysisException();\n        }\n";
$a2="            if (ExpressionAnalyzer::analyze(\$statements_analyzer, \$cond, \$if_conditional_context) === false) {\n                throw new ScopeAnalysisException();\n            }\n";
file_put_contents(__DIR__.'/stats-edits.json', json_encode([
[$C,"            return self::\$combinations[\$key][0];","            $M::hit('combine hit'); return self::\$combinations[\$key][0];"],
[$C,"        \$combined = self::combineAnew(\n","        \$memo_start = hrtime(true); \$combined = self::combineAnew(\n"],
[$C,"        if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;","        $M::time('combine miss', \$memo_start); if (TypeExpander::isUnfoldingAny()) {\n            return \$combined;"],
[$C,"        if (count(self::\$combinations) >= self::MAX_COMBINATIONS) {","        $M::hit('combine stored'); if (count(self::\$combinations) >= self::MAX_COMBINATIONS) { $M::hit('combine reset');"],
[$E,"            return self::\$expanded[\$id][\$context_key][1];","            $M::hit('expand hit'); return self::\$expanded[\$id][\$context_key][1];"],
[$E,"        \$expanded = \$this->expandAnew(\$return_type);","        $M::hit('expand miss'); \$expanded = \$this->expandAnew(\$return_type);"],
[$E,"            return \$this->expandAnew(\$return_type);","            $M::hit('expand skipped'); return \$this->expandAnew(\$return_type);"],
[$E,"            if (count(self::\$expanded) >= self::MAX_EXPANDED) {","            $M::hit('expand stored'); if (count(self::\$expanded) >= self::MAX_EXPANDED) { $M::hit('expand reset');"],
[$I,$a1,"        \$memo_t=$M::enter(\$externally_applied_if_cond_expr !== \$cond);\n".str_replace('throw new',$M.'::$inside=false; throw new',$a1)."        $M::leave('cond: first operand twice', \$memo_t);\n"],
[$I,$a2,"            \$memo_t=$M::enter(\$externally_applied_if_cond_expr === \$cond);\n".str_replace('throw new',$M.'::$inside=false; throw new',$a2)."            $M::leave('cond: or twice', \$memo_t);\n"],
], JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT));

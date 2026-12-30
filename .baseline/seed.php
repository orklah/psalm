<?php
// seed.php <A|B|C|D> [base.json]
require __DIR__.'/annot.php'; ini_set('memory_limit','-1'); $v=$argv[1]; $A=new Annot; $S='src/Psalm/';
$NF='non-falsy-string|null'; $names=null; $type=$NF;
$sub=function(string $f,string $a,string $b){ $c=file_get_contents($f); if(substr_count($c,$a)!==1)throw new Exception("$f: ".substr_count($c,$a)." x $a"); file_put_contents($f,str_replace($a,$b,$c)); };
if($v==='A'){
 $E=$S.'Internal/Analyzer/Statements/Expression/ExpressionIdentifier.php'; $C=$S.'Internal/Analyzer/Statements/Expression/Fetch/ConstFetchAnalyzer.php';
 $sub($E,"            /** @var non-empty-string */\n            return \$stmt->getAttribute('function_call_id');","            /** @var non-falsy-string */\n            return \$stmt->getAttribute('function_call_id');");
 $sub($C,"        \$const_name = \$stmt->name->toString();\n\n        if (in_array(strtolower(\$const_name), ['true', 'false', 'null'], true)\n            || self::getFetchedConstType","        /** @var non-falsy-string \$const_name no name of the code is '0' */\n        \$const_name = \$stmt->name->toString();\n\n        if (in_array(strtolower(\$const_name), ['true', 'false', 'null'], true)\n            || self::getFetchedConstType");
 foreach(['getVarId','getRootVarId','getExtendedVarId','getFunctionCallId','getCallArgumentsId'] as $m)$A->ret($E,$m,$NF);
 $A->ret($C,'getUndeclaredConstVarId',$NF); $names='/^(\w*var_id|key|\w*var_name|nk|base_key)$/';
} elseif($v==='B'){
 $type='lowercase-string&non-falsy-string|null';
 $sub('stubs/CoreGenericFunctions.phpstub'," *     \$string is non-empty-string ? non-empty-lowercase-string : lowercase-string\n"," *     \$string is non-falsy-string\n *     ? lowercase-string&non-falsy-string\n *     : (\$string is non-empty-string ? non-empty-lowercase-string : lowercase-string)\n");
 $A->ret($S.'Internal/MethodIdentifier.php','__toString','non-falsy-string'); $A->prop($S.'Context.php','calling_method_id',$type); $names='/^calling_method_id$/';
} elseif($v==='C'){
 foreach(['self','parent'] as $p)$A->prop($S.'Context.php',$p,$NF);
 foreach(['StatementsSource.php','Internal/Analyzer/SourceAnalyzer.php','Internal/Analyzer/ClassLikeAnalyzer.php','Internal/Analyzer/ClosureAnalyzer.php','Internal/Analyzer/FileAnalyzer.php','Internal/Analyzer/StatementsAnalyzer.php'] as $f)foreach(['getFQCLN','getParentFQCLN'] as $m)
  if($n=$A->method($S.$f,$m))if($n->returnType instanceof PhpParser\Node\NullableType)$A->ret($S.$f,$m,$NF); else $A->ret($S.$f,$m,'non-falsy-string');
 $A->prop($S.'Storage/ClassLikeStorage.php','parent_class',$NF);
 $names='/^(\w*fq_class_name|context_self|this_class_name|self|calling_class_name|parent_fqcln|self_fqcln)$/';
} else {
 $A->ret($S.'Type/Atomic/HasIntersectionTrait.php','replaceIntersectionTemplateTypesWithStandins','non-empty-array<string, TNamedObject|TTemplateParam|TIterable|TObjectWithProperties|TCallableObject>|null');
 $A->ret($S.'Config.php','locateConfigFile',$NF); $A->ret($S.'Config.php','getLowestPhpVersion',$NF); $A->ret($S.'Config.php','getPHPVersionFromComposerJson',$NF);
 $c=file_get_contents($f=$S.'Storage/ClassLikeStorage.php'); $c=preg_replace('~@var array<string, array<string, Union>>\|null(?=\s*\*/\s*public \?array \$template_extended_params)~','@var non-empty-array<string, array<string, Union>>|null',$c,-1,$k); if($k!==1)throw new Exception("tep $k"); file_put_contents($f,$c);
}
if($names)foreach(json_decode(file_get_contents($argv[2]),true) as $j)if($j['type']==='RiskyTruthyFalsyComparison'&&preg_match('/^!?\$(\w+)$/',trim($j['selected_text']),$m)&&preg_match($names,$m[1])){
 $f=str_replace('\\','/',$j['file_name']); $fn=$A->enclosing($f,$j['line_from']); $ok=$fn&&$A->param($f,$fn,$m[1],$type); echo $ok?'SEED ':'local ',"$f:{$j['line_from']} {$j['selected_text']}\n"; }
echo $A->flush()," edits\n";

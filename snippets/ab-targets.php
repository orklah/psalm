<?php
// PR => [label => regex on the whole collapsed stack line]. A sample counts for a label when its stack matches.
return [
    15757 => [
        'FileFilter::allows' => '/FileFilter::allows/',
        'Config::isInProjectDirs' => '/Config::isInProjectDirs/',
    ],
    15758 => [
        'getExtensions' => '/InternalCallMapHandler::getExtensions/',
        'getIntroducingPhpVersionId' => '/InternalCallMapHandler::getIntroducingPhpVersionId/',
    ],
    15759 => [
        'DocComment::parse*' => '/DocComment::parse/',
        'getTypeAliasesFromComment' => '/getTypeAliasesFromComment/',
    ],
    15760 => [
        'Clause::calculateNegation' => '/Clause::calculateNegation/',
        'Clause::__construct' => '/Clause::__construct/',
    ],
    15762 => [
        'getSignatureReturnType' => '/InternalCallMapHandler::getSignatureReturnType/',
        'InternalCallMapHandler::getCallMap' => '/InternalCallMapHandler::getCallMap/',
    ],
    15763 => [
        'getLibraryStubs' => '/Config::getLibraryStubs|LibraryStubSymbols/',
    ],
    15764 => [
        'AssignmentMapVisitor traversal' => '/LoopAnalyzer::[A-Za-z]+;PhpParser\\\\NodeTraverser::traverse/',
    ],
    15765 => [
        'Union build (ctor/getBuilder/freeze)' => '/(Union|MutableUnion)::(__construct|getBuilder|freeze|fromKeyedTypes)/',
    ],
    15767 => [
        'Atomic getKey/getId' => '/Atomic\\\\T[A-Za-z]+::(getKey|getId)\b/',
    ],
    15769 => [
        'ConstantTypeResolver::resolve' => '/ConstantTypeResolver::resolve/',
        'getClassConstantType' => '/ClassLikes::getClassConstantType/',
    ],
    15842 => [
        'NodeTable::encode' => '/NodeTable::encode/',
        'CodeLocation::getCompactState' => '/CodeLocation::getCompactState/',
    ],
    15843 => [
        'returnsThisArgument' => '/MethodCallPurityAnalyzer::returnsThisArgument/',
        'markFuncCallReturningThis' => '/MethodCallPurityAnalyzer::markFuncCallReturningThis/',
    ],
    15845 => [
        'linkGeneratorSends' => '/TaintFlowGraph::linkGeneratorSends/',
    ],
    16255 => [
        'getFunctionLikeStorage' => '/FunctionLikeAnalyzer::getFunctionLikeStorage/',
        'Methods::getStorage' => '/Methods::getStorage/',
        'MethodAnalyzer::getMethodId' => '/MethodAnalyzer::getMethodId/',
    ],
    16260 => [
        'Algebra::simplifyCNF' => '/Algebra::simplifyCNF/',
    ],
    16256 => [
        'containsFromTypeVariable' => '/::containsFromTypeVariable/',
        'LoopAnalyzer::differ' => '/LoopAnalyzer::differ/',
        'combineKeyedTypes' => '/TypeAnalyzer::combineKeyedTypes/',
    ],
    16265 => [
        'ReturnTypeCollector::getReturnTypes' => '/ReturnTypeCollector::getReturnTypes/',
        'ReturnTypeCollector::getYieldTypes' => '/ReturnTypeCollector::getYieldTypes/',
    ],
    16264 => [
        'scrapeTypeProperties (self)' => '/TypeCombiner::scrapeTypeProperties$/',
        'scrapeTypeProperties (incl.)' => '/TypeCombiner::scrapeTypeProperties/',
        'TypeCombiner::combine (incl.)' => '/TypeCombiner::combine\b/',
    ],
];

<?php
// r3-ra-apply.php <psalm checkout>: round-3 "repeated-analysis" census probes, all gated by env RA_OUT (a directory).
//  - trait methods: each analysis of a trait method for a using class (ClassAnalyzer::analyzeClassMethod with a
//    TraitAnalyzer source) logs trait, method, user, ns, a syntactic class-dependence summary of the body, the hash of
//    the issues it added and of the expression types it inferred (the user's name replaced by USER) to
//    RA_OUT/traits-<pid>.jsonl;
//  - loops: each LoopAnalyzer::analyze() call is timed (inclusive, and up to the end of its first body pass), with
//    the body passes it made and its nesting depth; aggregated by place, written at shutdown to RA_OUT/loops-<pid>.json.
[, $root] = $argv;

function ra_patch(string $file, string $anchor, string $replacement): void
{
    $code = file_get_contents($file);
    $n = substr_count($code, $anchor);
    if ($n !== 1) {
        fwrite(STDERR, "anchor found $n times in $file:\n$anchor\n");
        exit(1);
    }
    file_put_contents($file, str_replace($anchor, $replacement, $code));
}

// ---------------------------------------------------------------- trait methods
$ca = $root . '/src/Psalm/Internal/Analyzer/ClassAnalyzer.php';

ra_patch(
    $ca,
    "        \$method_context->collect_exceptions = \$config->check_for_throws_docblock;\n",
    "        \$method_context->collect_exceptions = \$config->check_for_throws_docblock;\n"
    . "        \$ra_trait = getenv('RA_OUT') !== false && \$source instanceof TraitAnalyzer;\n"
    . "        if (\$ra_trait) {\n"
    . "            \$ra_issues_before = array_keys(IssueBuffer::getIssuesDataForFile(\$source->getFilePath()));\n"
    . "            \$ra_t0 = hrtime(true);\n"
    . "        }\n",
);

ra_patch(
    $ca,
    "        if (!\$method_already_analyzed\n            && !\$class_context->collect_initializations\n        ) {\n"
    . "            \$codebase->analyzer->setAnalyzedMethod(\$included_file_path, \$trait_safe_method_id);\n",
    "        if (\$ra_trait) {\n"
    . "            \\Psalm\Internal\RaProbe::trait(\$ra_t0, \$source, \$stmt, \$class_context, \$class_storage, \$type_provider,"
    . " \$ra_issues_before, \$codebase);\n"
    . "        }\n"
    . "        if (!\$method_already_analyzed\n            && !\$class_context->collect_initializations\n        ) {\n"
    . "            \$codebase->analyzer->setAnalyzedMethod(\$included_file_path, \$trait_safe_method_id);\n",
);

// ---------------------------------------------------------------- loops
$la = $root . '/src/Psalm/Internal/Analyzer/Statements/Block/LoopAnalyzer.php';

ra_patch(
    $la,
    "    public static function analyze(\n        StatementsAnalyzer \$statements_analyzer,\n",
    "    public static function analyze(\n"
    . "        StatementsAnalyzer \$statements_analyzer,\n"
    . "        array \$stmts,\n"
    . "        array \$pre_conditions,\n"
    . "        array \$post_expressions,\n"
    . "        LoopScope \$loop_scope,\n"
    . "        ?Context &\$continue_context = null,\n"
    . "        bool \$is_do = false,\n"
    . "        bool \$always_enters_loop = false,\n"
    . "        bool \$only_last_condition_decides = false,\n"
    . "    ): ?bool {\n"
    . "        if (getenv('RA_OUT') === false) {\n"
    . "            return self::raAnalyze(\$statements_analyzer, \$stmts, \$pre_conditions, \$post_expressions, \$loop_scope,"
    . " \$continue_context, \$is_do, \$always_enters_loop, \$only_last_condition_decides);\n"
    . "        }\n"
    . "        \$ra = \\Psalm\Internal\RaProbe::loopStart();\n"
    . "        \$r = self::raAnalyze(\$statements_analyzer, \$stmts, \$pre_conditions, \$post_expressions, \$loop_scope,"
    . " \$continue_context, \$is_do, \$always_enters_loop, \$only_last_condition_decides);\n"
    . "        \$ra_node = \$stmts[0] ?? \$pre_conditions[0] ?? null;\n"
    . "        \\Psalm\Internal\RaProbe::loopEnd(\$ra, \$statements_analyzer->getFilePath(), \$ra_node ? \$ra_node->getStartLine() : 0,"
    . " \$statements_analyzer->getSource() instanceof \\Psalm\\Internal\\Analyzer\\FunctionLikeAnalyzer"
    . " ? \$statements_analyzer->getSource()->getId() : '(file)');\n"
    . "        return \$r;\n"
    . "    }\n\n"
    . "    private static function raAnalyze(\n        StatementsAnalyzer \$statements_analyzer,\n",
);

// end of the first body pass (the multi-pass branch): the passes loop starts right after
ra_patch(
    $la,
    "            \$max_passes = \$assignment_depth;\n",
    "            \\Psalm\Internal\RaProbe::firstPassDone();\n            \$max_passes = \$assignment_depth;\n",
);

ra_patch(
    $la,
    "                \$statements_analyzer->analyze(\$stmts, \$continue_context, null, \$loop_scope->body_start);\n",
    "                \\Psalm\Internal\RaProbe::extraPass(\$i, \$assignment_depth);\n"
    . "                \$statements_analyzer->analyze(\$stmts, \$continue_context, null, \$loop_scope->body_start);\n",
);

foreach (['widening' => "                        ++\$widening_passes;\n",
    'propagation' => "                        ++\$propagation_passes;\n",
    'bitwise' => "                    ++\$bitwise_passes;\n",
    'dataflow' => "                    \$data_flow_pass_added = true;\n"] as $reason => $anchor
) {
    ra_patch($la, $anchor, $anchor . str_repeat(' ', strlen($anchor) - strlen(ltrim($anchor)))
        . "\Psalm\Internal\RaProbe::reason('$reason');\n");
}

// ---------------------------------------------------------------- the probe class, loaded by the autoloader
$probe = <<<'PHP'
<?php

namespace Psalm\Internal;

use PhpParser\Node;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\SourceAnalyzer;
use Psalm\Internal\Provider\NodeDataProvider;
use Psalm\IssueBuffer;
use Psalm\Storage\ClassLikeStorage;

final class RaProbe
{
    /** @var array<string, array> */
    private static array $loops = [];
    /** @var list<array{int, int, int}> start ns, first-pass end ns, extra passes */
    private static array $stack = [];
    private static bool $registered = false;
    /** @var array<string, array> syntactic summaries by trait method */
    private static array $syntax = [];

    private static function out(): string
    {
        return rtrim((string) getenv('RA_OUT'), '/');
    }

    private static function register(): void
    {
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'dump']);
        }
    }

    public static function loopStart(): int
    {
        self::register();
        self::$stack[] = [hrtime(true), 0, 0, [], null, 0, []];
        return count(self::$stack) - 1;
    }

    public static function firstPassDone(): void
    {
        $i = count(self::$stack) - 1;
        if ($i >= 0) {
            self::$stack[$i][1] = hrtime(true);
        }
    }

    public static function reason(string $r): void
    {
        $i = count(self::$stack) - 1;
        if ($i >= 0) {
            self::$stack[$i][3][] = $r;
        }
    }

    /** a pass after the first: why it was scheduled (depth of the assignment map, or the reason queued for it) */
    public static function extraPass(int $pass, int $depth): void
    {
        $i = count(self::$stack) - 1;
        if ($i < 0) {
            return;
        }
        $now = hrtime(true);
        self::closePass($i, $now);
        self::$stack[$i][2]++;
        $reason = $pass < $depth ? 'depth' : (array_shift(self::$stack[$i][3]) ?? 'other');
        self::$stack[$i][4] = $reason;
        self::$stack[$i][5] = $now;
    }

    private static function closePass(int $i, int $now): void
    {
        if (self::$stack[$i][4] !== null) {
            $r = self::$stack[$i][4];
            self::$stack[$i][6][$r] = (self::$stack[$i][6][$r] ?? [0, 0]);
            self::$stack[$i][6][$r][0]++;
            self::$stack[$i][6][$r][1] += $now - self::$stack[$i][5];
        }
    }

    /** @var array<string, array{int, int, int, int}> passes all, ns top-level, passes top-level, loops top-level */
    private static array $reasons = [];

    public static function loopEnd(int $depth, string $file, int $line, string $fn): void
    {
        $end = hrtime(true);
        self::closePass(count(self::$stack) - 1, $end);
        [$start, $first_end, $extra, , , , $by_reason] = array_pop(self::$stack);
        foreach ($by_reason as $reason => [$n, $ns]) {
            $rr = self::$reasons[$reason] ?? [0, 0, 0];
            $rr[0] += $n;
            if ($depth === 0) {
                $rr[1] += $ns;
                $rr[2] += $n;
            }
            self::$reasons[$reason] = $rr;
        }
        $key = $file . ':' . $line;
        $r = self::$loops[$key] ?? ['file' => $file, 'line' => $line, 'fn' => $fn, 'calls' => 0, 'calls_top' => 0,
            'extra' => 0, 'extra_top' => 0, 'ns' => 0, 'ns_top' => 0, 'extra_ns_top' => 0, 'max_depth' => 0,
            'max_extra' => 0];
        $r['calls']++;
        $r['extra'] += $extra;
        $r['ns'] += $end - $start;
        $r['max_depth'] = max($r['max_depth'], $depth);
        $r['max_extra'] = max($r['max_extra'], $extra);
        if ($depth === 0) {
            $r['calls_top']++;
            $r['extra_top'] += $extra;
            $r['ns_top'] += $end - $start;
            if ($first_end) {
                $r['extra_ns_top'] += $end - $first_end;
            }
        }
        self::$loops[$key] = $r;
    }

    public static function dump(): void
    {
        if (self::$loops) {
            file_put_contents(self::out() . '/loops-' . getmypid() . '.json', json_encode(array_values(self::$loops), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));
            file_put_contents(self::out() . '/reasons-' . getmypid() . '.json', json_encode(self::$reasons));
        }
    }

    private static function syntax(SourceAnalyzer $source, Node\Stmt\ClassMethod $stmt): array
    {
        $key = strtolower($source->getFQCLN() . '::' . $stmt->name->name);
        if (isset(self::$syntax[$key])) {
            return self::$syntax[$key];
        }
        $f = new NodeFinder();
        $s = ['this' => 0, 'self' => 0, 'static' => 0, 'parent' => 0, 'class_const' => 0, 'dyn' => 0,
            'stmts' => 0, 'loops' => 0];
        foreach ($f->find($stmt->stmts ?? [], static fn(Node $n): bool => true) as $n) {
            $s['stmts']++;
            if ($n instanceof Node\Expr\Variable) {
                if ($n->name === 'this') {
                    $s['this']++;
                } elseif (!is_string($n->name)) {
                    $s['dyn']++;
                }
            } elseif ($n instanceof Node\Name) {
                $l = $n->toLowerString();
                if (isset($s[$l]) && in_array($l, ['self', 'static', 'parent'], true)) {
                    $s[$l]++;
                }
            } elseif ($n instanceof Node\Scalar\MagicConst\Class_ || $n instanceof Node\Scalar\MagicConst\Method) {
                $s['class_const']++;
            } elseif ($n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name) {
                $l = $n->name->toLowerString();
                if (in_array($l, ['get_class', 'get_called_class', 'get_object_vars', 'func_get_args',
                    'compact', 'extract', 'property_exists', 'method_exists'], true)) {
                    $s['dyn']++;
                }
            } elseif ($n instanceof Node\Stmt\For_ || $n instanceof Node\Stmt\Foreach_
                || $n instanceof Node\Stmt\While_ || $n instanceof Node\Stmt\Do_
            ) {
                $s['loops']++;
            }
        }
        foreach ($stmt->params as $p) {
            if ($p->type instanceof Node\Name && in_array($p->type->toLowerString(), ['self', 'static'], true)) {
                $s['self']++;
            }
        }
        if ($stmt->returnType instanceof Node\Name
            && in_array($stmt->returnType->toLowerString(), ['self', 'static'], true)
        ) {
            $s['self']++;
        }
        $doc = (string) $stmt->getDocComment()?->getText();
        $s['doc_self'] = (int) preg_match('/\b(self|static|\$this)\b/i', $doc);
        return self::$syntax[$key] = $s;
    }

    public static function trait(
        int $t0,
        SourceAnalyzer $source,
        Node\Stmt\ClassMethod $stmt,
        Context $class_context,
        ClassLikeStorage $class_storage,
        NodeDataProvider $type_provider,
        array $issues_before,
        Codebase $codebase,
    ): void {
        $ns = hrtime(true) - $t0;
        $user = (string) $class_context->self;
        $trait = (string) $source->getFQCLN();
        $quote = static fn(string $s): string => preg_quote($s, '/');
        $norm_re = '/(?<![\w\\\\])\\\\?' . $quote($user) . '(?![\w\\\\])/i';
        $norm = static fn(string $s): string => preg_replace($norm_re, 'USER', $s) ?? $s;

        $issues = IssueBuffer::getIssuesDataForFile($source->getFilePath());
        $new = array_diff_key($issues, array_flip($issues_before));
        $issue_lines = [];
        foreach ($new as $issue) {
            $issue_lines[] = $issue->type . ':' . $issue->line_from . ':' . $issue->column_from . ':'
                . $norm($issue->message);
        }
        sort($issue_lines);

        $types = (fn(): \SplObjectStorage => $this->node_types)->call($type_provider);
        $type_lines = [];
        $user_named = 0;
        foreach ($types as $node) {
            $id = $types[$node]->getId();
            $n = $norm($id);
            if ($n !== $id) {
                $user_named++;
            }
            $type_lines[] = $node->getStartFilePos() . ':' . $node->getType() . ':' . $n;
        }
        sort($type_lines);

        $line = json_encode([
            'trait' => $trait,
            'm' => $stmt->name->name,
            'user' => $user,
            'ns' => $ns,
            'file' => $source->getFilePath(),
            'syn' => self::syntax($source, $stmt),
            'caps' => $class_storage->capabilities ?? null,
            'tpl' => $class_storage->template_extended_params !== null
                ? count($class_storage->template_extended_params) : 0,
            'issues' => count($issue_lines),
            'ih' => md5(implode("\n", $issue_lines)),
            'th' => md5(implode("\n", $type_lines)),
            'nt' => count($type_lines),
            'user_named' => $user_named,
            'taint' => $codebase->taint_flow_graph !== null,
        ]);
        file_put_contents(self::out() . '/traits-' . getmypid() . '.jsonl', $line . "\n", FILE_APPEND);
    }
}
PHP;

file_put_contents($root . '/src/Psalm/Internal/RaProbe.php', $probe);
echo "probes inserted\n";

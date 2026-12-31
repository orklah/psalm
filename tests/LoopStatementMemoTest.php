<?php

declare(strict_types=1);

namespace Psalm\Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Context;
use Psalm\Internal\Analyzer\StatementMemo\StatementMemo;
use Psalm\IssueBuffer;

use function implode;
use function sort;

/**
 * A pass over a loop does again what the pass before did with the statements that start the same way (StatementMemo):
 * the issues, the types and the taints are those of a pass that analyses every statement
 */
final class LoopStatementMemoTest extends TestCase
{
    private const HEADER = '<?php
        /** @psalm-taint-source input */
        function src(): string { return (string) random_int(0, 9); }
        function mix(): mixed { return rand(0, 1) ? 1 : "m"; }
        function take(mixed ...$v): void { var_export($v); }
        final class Box {
            public ?string $p = null;
            public ?Box $next = null;
            /** @var list<string> */
            public array $items = [];
            public function change(): void { $this->p = rand(0, 1) ? "x" : null; }
            public function get(): ?string { return $this->p; }
        }
        ';

    #[Override]
    public function tearDown(): void
    {
        StatementMemo::$is_enabled = true;

        parent::tearDown();
    }

    #[DataProvider('providerLoops')]
    public function testSameAsAnalysingAgain(string $code): void
    {
        $issues = [];

        foreach ([false, true] as $is_enabled) {
            StatementMemo::$is_enabled = $is_enabled;
            $this->tearDown();
            StatementMemo::$is_enabled = $is_enabled;
            $this->setUp();

            $this->testConfig->throw_exception = false;
            $this->project_analyzer->setPhpVersion('8.3', 'tests');
            $this->project_analyzer->getCodebase()->reportUnusedVariables();
            $this->project_analyzer->trackTaintedInputs();
            $this->addFile('somefile.php', self::HEADER . $code);
            $this->analyzeFile('somefile.php', new Context(), true, true);

            $issues[$is_enabled] = [];

            foreach (IssueBuffer::getIssuesDataForFile('somefile.php') as $issue) {
                $issues[$is_enabled][] = $issue->line_from . ':' . $issue->column_from . ' ' . $issue->type . ' '
                    . $issue->message . ' ' . ($issue->taint_trace === null ? '' : self::getTrace($issue->taint_trace));
            }

            sort($issues[$is_enabled]);
        }

        $this->assertStringContainsString('Trace', implode("\n", $issues[true]));
        $this->assertSame(implode("\n", $issues[false]), implode("\n", $issues[true]));
    }

    private static function getTrace(array $trace): string
    {
        $labels = [];

        foreach ($trace as $node) {
            $labels[] = $node->label ?? '';
        }

        return implode(' <- ', $labels);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function providerLoops(): array
    {
        $loops = [
            'chainOfCopies' => '
                $a = $b = $c = null;
                foreach ($l as $v) {
                    /** @psalm-trace $a, $b, $c */
                    take($c);
                    $c = $b;
                    $b = $a;
                    $a = $v;
                }
                /** @psalm-trace $a, $b, $c */
                take($a, $b, $c);',
            'otherVariablesAtBreakAndContinue' => '
                $a = $b = null;
                foreach ($l as $v) {
                    if ($v === "stop") {
                        break;
                    }
                    if ($v === "next") {
                        $b = 1;
                        continue;
                    }
                    /** @psalm-trace $a, $b */
                    take($a, $b);
                    $a = $v === "x" ? 1.5 : $b;
                    $d = $a;
                }
                /** @psalm-trace $a, $b, $d */
                take($a, $b, $d);',
            'variableDefinedLaterAtBreak' => '
                while (rand(0, 5)) {
                    if (rand(0, 1)) {
                        break;
                    }
                    if (rand(0, 1)) {
                        continue;
                    }
                    $x = rand(0, 1) ? "a" : 5;
                    $y = [$x];
                }
                /** @psalm-trace $x, $y */
                take($x, $y);',
            'nestedLoops' => '
                $a = null;
                $n = 0;
                foreach ($l as $v) {
                    $first = true;
                    foreach ($l as $w) {
                        if ($first) {
                            $first = false;
                            continue;
                        }
                        if ($w === $v) {
                            $a = $w;
                            break;
                        }
                        ++$n;
                    }
                    while ($n > 10) {
                        $n -= 3;
                        if ($a === null) {
                            continue 2;
                        }
                    }
                    /** @psalm-trace $a, $n, $first */
                    take($a);
                }
                /** @psalm-trace $a, $n, $first */
                take($a);',
            'switchInLoop' => '
                $state = "start";
                $token = null;
                $depth = 0;
                while (rand(0, 9)) {
                    switch ($state) {
                        case "start":
                            if (rand(0, 1)) {
                                $state = "inner";
                                continue 2;
                            }
                            $token = src();
                            break;
                        case "inner":
                            $depth++;
                            if ($depth > 3) {
                                $state = "end";
                                break 2;
                            }
                            // no break
                        default:
                            $state = "start";
                    }
                    /** @psalm-trace $state, $token, $depth */
                    take($state, $token);
                }
                /** @psalm-trace $state, $token, $depth */
                echo (string) $token;',
            'taintThroughSeveralPasses' => '
                $a = $b = $c = "";
                foreach ($l as $_) {
                    echo $c;
                    if (rand(0, 1)) { $c = $b; }
                    if (rand(0, 1)) { $b = $a; }
                    if (rand(0, 1)) { $a = src(); }
                    /** @psalm-trace $a, $b, $c */
                    take(1);
                }',
            'propertyChangedByACall' => '
                $box = new Box();
                $other = new Box();
                $s = "";
                foreach ($l as $v) {
                    if ($box->p !== null) {
                        $s = $box->p;
                    }
                    /** @psalm-trace $s, $box->p, $other->p */
                    take($s);
                    if ($v === "c") {
                        $other->change();
                    }
                    $box->p = $other->get();
                    if ($box->p === null) {
                        $box->p = src();
                    }
                    echo $box->p;
                }
                /** @psalm-trace $s, $box->p */
                take($s);',
            'propertyThePassForgets' => '
                $box = new Box();
                $box->p = "a";
                foreach ($l as $v) {
                    /** @psalm-trace $box->p */
                    take($v);
                    if ($v === "a") {
                        take($box);
                    } else {
                        $box->change();
                    }
                    $box->p = $box->p === null ? "b" : null;
                }',
            'mixedAssignments' => '
                $a = mix();
                foreach ($l as $v) {
                    $b = mix();
                    $c = $a;
                    if (is_string($b)) {
                        $a = $b;
                    } else {
                        $a = mix();
                    }
                    if (is_int($c)) {
                        take($c + 1);
                    }
                    /** @psalm-trace $a, $b, $c */
                    take($a, $v);
                }',
            'conditionsKeptAfterTheStatement' => '
                $a = rand(0, 1) ? "a" : null;
                $b = rand(0, 1) ? 1 : null;
                foreach ($l as $v) {
                    if ($a === null && $b === null) {
                        continue;
                    }
                    if ($a === null) {
                        /** @psalm-trace $b */
                        take($b);
                    }
                    if ($v === "z") {
                        $a = null;
                    }
                    /** @psalm-trace $a, $b */
                    take($a, $b);
                }',
            'tryInLoop' => '
                $a = null;
                $e = null;
                foreach ($l as $v) {
                    try {
                        if ($v === "t") {
                            throw new Exception("e");
                        }
                        $a = $v;
                        if ($a === "c") {
                            continue;
                        }
                    } catch (Exception $e) {
                        $a = $e->getMessage();
                        break;
                    } finally {
                        take($a);
                        $done = $a;
                    }
                    /** @psalm-trace $a, $e, $done */
                    take($a);
                }
                /** @psalm-trace $a, $e, $done */
                take($a);',
            'loopInTry' => '
                $a = null;
                try {
                    foreach ($l as $v) {
                        if ($a !== null) {
                            take($a);
                        }
                        $a = $v === "n" ? 1 : src();
                        if ($v === "r") {
                            return;
                        }
                        /** @psalm-trace $a */
                        take($v);
                    }
                } finally {
                    /** @psalm-trace $a */
                    echo $a;
                }',
            'typeVariables' => '
                $o = new ArrayObject();
                $m = new SplObjectStorage();
                foreach ($l as $v) {
                    $o[] = $v;
                    foreach ($o as $item) {
                        /** @psalm-trace $item */
                        take($item);
                    }
                    if (count($o) > 2) {
                        $o->append(3);
                    }
                    $m[new Box()] = $v;
                    /** @psalm-trace $o, $m */
                    take($o);
                }',
            'typeRead' => '
                $a = null;
                foreach ($l as $v) {
                    $a = rand(0, 1) ? 5 : $v;
                    $t = gettype($a);
                    if (rand(0, 1)) {
                        $a = "x";
                    }
                    if ($t === "integer") {
                        /** @psalm-trace $a, $t */
                        take($a);
                    }
                }',
            'arrayWrites' => '
                $a = [];
                $b = ["k" => null, "n" => 0];
                foreach ($l as $i => $v) {
                    if (isset($a[$v])) {
                        $a[$v][] = $i;
                    } else {
                        $a[$v] = [$i];
                    }
                    $b["k"] = $b["n"] > 2 ? src() : $b["k"];
                    $b["n"]++;
                    $b[$v] = $a[$v];
                    unset($a["gone"]);
                    /** @psalm-trace $a, $b */
                    take($i);
                }
                echo (string) $b["k"];',
            'variablesNotNamed' => '
                $a = null;
                foreach ($l as $v) {
                    $b = compact("a", "v");
                    /** @psalm-trace $b */
                    take($b);
                    foreach ($l as $w) {
                        $name = "a";
                        $$name = $w;
                    }
                    $a = src();
                }
                /** @psalm-trace $a */
                echo $a;',
            'references' => '
                $a = null;
                $f = function () use (&$a): void { $a = src(); };
                foreach ($l as $v) {
                    /** @psalm-trace $a */
                    take($a);
                    $f();
                    $r = &$l2[$v];
                    $r = $a;
                    unset($r);
                }
                /** @psalm-trace $a, $l2 */
                take($a);',
            'referenceOnlyInOnePass' => '
                $a = 1;
                $b = null;
                foreach ($l as $v) {
                    if ($b !== null) {
                        $c = &$a;
                        $c = $v;
                    }
                    $b = $v;
                    /** @psalm-trace $a, $b */
                    take($a);
                }
                /** @psalm-trace $a */
                take($a);',
            'staticAndGlobal' => '
                global $g;
                static $s = 0;
                foreach ($l as $v) {
                    $g = $v;
                    take($g);
                    $s++;
                    /** @psalm-trace $g, $s */
                    take($s);
                }',
            'closureInLoop' => '
                $fs = [];
                $a = null;
                foreach ($l as $v) {
                    $fs[] = fn(string $x): string => $x . $v . ($a ?? "");
                    $g = function () use ($a): ?string { return $a; };
                    $a = $g() ?? src();
                    /** @psalm-trace $a, $g */
                    take($a);
                }
                foreach ($fs as $f) {
                    echo $f("a");
                }',
            'unreachableInAPass' => '
                $a = 0;
                $z = null;
                foreach ($l as $v) {
                    if ($a === 1) {
                        $z = $v;
                        echo $z;
                    } elseif ($a === 2) {
                        exit($z ?? "");
                    }
                    $a = $a === 0 ? 1 : 2;
                    /** @psalm-trace $a, $z */
                    take($a);
                }',
            'docblockOnTheStatement' => '
                $a = null;
                foreach ($l as $v) {
                    take($a);
                    /** @var int $a */
                    take($v);
                    /** @psalm-trace $a */
                    take($v);
                    /** @psalm-suppress InvalidOperand, MixedOperand */
                    $a = $a . mix();
                }',
            'breakInFirstPassOnly' => '
                $a = null;
                do {
                    if ($a === null) {
                        $a = src();
                        $q = 1;
                        continue;
                    }
                    $q = $a;
                    echo $q;
                    if (strlen($a) > 2) {
                        $w = $q;
                        break;
                    }
                    /** @psalm-trace $a, $q, $w */
                    take($a);
                } while (rand(0, 3));
                /** @psalm-trace $a, $q, $w */
                take($a);',
            'switchLeftByANestedSwitch' => '
                $a = $b = null;
                foreach ($l as $v) {
                    switch ($v) {
                        case "a":
                            switch ($b) {
                                case 1:
                                    $a = 1;
                                    return;
                                default:
                                    $a = 2;
                                    break 2;
                            }
                        case "b":
                            $b = 1;
                            break;
                        default:
                            $a = $b;
                    }
                    /** @psalm-trace $a, $b */
                    take($a);
                }
                /** @psalm-trace $a, $b */
                take($a);',
        ];

        $cases = [];

        foreach ($loops as $name => $loop) {
            $cases[$name] = [
                '
        /** @param list<string> $l */
        function loop(array $l): void {' . $loop . '
        }',
            ];
        }

        $cases['globalScope'] = ['
            $a = null;
            foreach (["x", "y"] as $v) {
                if ($a !== null) {
                    take($a);
                }
                function_exists("foo") && take($v);
                $a = $v;
                /** @psalm-trace $a */
                take($v);
            }'];

        $cases['uninitializedProperties'] = ['
            final class C {
                public string $a;
                public string $b;
                /** @param list<string> $l */
                public function __construct(array $l) {
                    $x = null;
                    foreach ($l as $v) {
                        if ($v === "a") {
                            $this->a = $v;
                            $this->b = $v;
                            return;
                        }
                        if ($x === "b") {
                            $this->a = "b";
                            return;
                        }
                        $x = $v;
                        /** @psalm-trace $x */
                        take($x);
                    }
                    $this->a = $this->b = "";
                }
            }'];

        $cases['byReferenceParameter'] = ['
            /** @param list<string> $l */
            function f(array $l, ?string &$out): void {
                $x = null;
                foreach ($l as $v) {
                    if ($v === "r") {
                        return;
                    }
                    if ($x !== null) {
                        $out = $x;
                    }
                    $x = src();
                    /** @psalm-trace $out, $x */
                    take($x);
                }
            }
            f(["a"], $z);
            echo (string) $z;'];

        return $cases;
    }
}

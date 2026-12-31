<?php

declare(strict_types=1);

namespace Psalm\Tests\Loop;

use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Context;
use Psalm\Internal\Analyzer\IssueData;
use Psalm\IssueBuffer;
use Psalm\Tests\TestCase;

use function array_filter;
use function array_keys;
use function array_map;
use function array_unique;
use function array_values;
use function explode;
use function sort;
use function str_contains;
use function str_starts_with;

/**
 * What an iteration of a loop leaves in a variable reaches the next ones, also through several variables and through
 * the loops around it and in it
 */
final class CarriedFlowTest extends TestCase
{
    /**
     * The taints are expected on the lines marked `// tainted`, and only there
     */
    #[DataProvider('providerCarriedFlows')]
    public function testCarriedFlow(string $body): void
    {
        $code = '<?php
            /** @psalm-taint-source input */
            function src(): string { return (string) rand(0, 9); }
            final class Box { public string $p = ""; }
            /**
             * @param list<list<int>> $rows
             * @param list<int> $l
             */
            function f(array $rows, array $l, Box $o): void {
                ' . $body . '
            }';

        $this->testConfig->throw_exception = false;
        $file_path = self::$src_dir_path . 'somefile.php';
        $this->addFile($file_path, $code);
        $this->project_analyzer->setPhpVersion('8.0', 'tests');
        $this->project_analyzer->trackTaintedInputs();
        $this->analyzeFile($file_path, new Context(), false);

        $lines = array_values(array_unique(array_map(
            static fn(IssueData $issue): int => $issue->line_from,
            array_filter(
                IssueBuffer::getIssuesDataForFile($file_path),
                static fn(IssueData $issue): bool => str_starts_with($issue->type, 'Tainted'),
            ),
        )));
        sort($lines);

        self::assertSame(
            array_map(
                static fn(int $line): int => $line + 1,
                array_keys(array_filter(
                    explode("\n", $code),
                    static fn(string $line): bool => str_contains($line, '// tainted'),
                )),
            ),
            $lines,
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function providerCarriedFlows(): array
    {
        return [
            'chainOfAssignments' => ['
                $a = $b = $c = $d = "";
                foreach ($l as $_) {
                    echo $a; // tainted
                    $a = $b;
                    $b = $c;
                    $c = $d;
                    $d = src();
                }
                echo $a; // tainted'],
            'chainOfAssignmentsInInnerLoop' => ['
                $a = $b = $c = "";
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $a; // tainted
                        $a = $b;
                        $b = $c;
                        $c = src();
                    }
                }
                echo $a; // tainted'],
            'chainThroughThreeLoops' => ['
                $a = $b = $c = "";
                foreach ($rows as $_) {
                    echo $a; // tainted
                    foreach ($rows as $row) {
                        $a = $b;
                        foreach ($row as $_) {
                            $b = $c;
                            $c = src();
                        }
                    }
                }'],
            'innerLoopSwapsWhatTheOuterOneAssigns' => ['
                $a = $b = "";
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $a; // tainted
                        [$a, $b] = [$b, $a];
                    }
                    $b = src();
                }'],
            'resetBeforeTheInnerLoop' => ['
                foreach ($rows as $row) {
                    $a = "";
                    echo $a;
                    foreach ($row as $_) {
                        echo $a; // tainted
                        $a = src();
                    }
                    echo $a; // tainted
                }'],
            'overwrittenBeforeItIsRead' => ['
                $a = "";
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        $a = "x";
                        echo $a;
                        $a = src();
                        $a = "y";
                    }
                    echo $a;
                }'],
            'beforeAContinue' => ['
                $a = "";
                foreach ($rows as $row) {
                    foreach ($row as $i) {
                        echo $a; // tainted
                        if ($i > 3) {
                            $a = src();
                            continue;
                        }
                        $a = "x";
                    }
                }'],
            'beforeAContinueOfTheOuterLoop' => ['
                $a = $b = "";
                foreach ($rows as $row) {
                    echo $b; // tainted
                    $b = $a;
                    foreach ($row as $i) {
                        if ($i > 3) {
                            $a = src();
                            continue 2;
                        }
                    }
                    $a = "x";
                }'],
            'beforeABreak' => ['
                $a = $b = "";
                foreach ($rows as $row) {
                    echo $b; // tainted
                    foreach ($row as $i) {
                        $b = $a;
                        if ($i > 3) {
                            $a = src();
                            break;
                        }
                        $a = "x";
                    }
                }
                echo $a; // tainted'],
            'reference' => ['
                $a = $b = "";
                $r = &$a;
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $a; // tainted
                        $r = $b;
                        $b = src();
                    }
                }'],
            'propertyAndItem' => ['
                $o->p = "";
                $q = ["k" => ""];
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $o->p; // tainted
                        $o->p = $q["k"];
                        $q["k"] = src();
                    }
                }'],
            'whileInFor' => ['
                $a = $b = "";
                for ($i = 0; $i < 9; $i++) {
                    $n = 0;
                    while ($n < 3) {
                        echo $a; // tainted
                        $a = $b;
                        $n++;
                    }
                    $b = src();
                }'],
            'doWhileInForeach' => ['
                $a = $b = "";
                foreach ($l as $_) {
                    do {
                        echo $a; // tainted
                        $a = $b;
                        $b = src();
                    } while (rand(0, 1));
                }'],
            'closureCalledInTheInnerLoop' => ['
                $a = $b = "";
                $set = static function (string $v) use (&$b): void { $b = $v; };
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $a; // tainted
                        $a = $b;
                        $set(src());
                    }
                }'],
            'finallyInTheInnerLoop' => ['
                $a = $b = "";
                foreach ($rows as $row) {
                    foreach ($row as $_) {
                        echo $a; // tainted
                        try {
                            $a = $b;
                            strlen($a);
                        } finally {
                            $b = src();
                        }
                    }
                }'],
        ];
    }
}

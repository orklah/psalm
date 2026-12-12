<?php

declare(strict_types=1);

namespace Psalm\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Context;
use Psalm\IssueBuffer;

final class ProbeTest extends TestCase
{
    public static function cases(): iterable
    {
        foreach (TaintTest::providerHelpersThatAreNotSpecialized() as $name => [$helper]) {
            foreach ([10, 100, 150, 200, 300, 400, 600] as $n) {
                yield "sinks $name $n" => [$helper, $n];
            }
        }
        foreach ([10, 300, 400, 500, 750, 1000, 1500] as $n) {
            yield "keys $n" => [null, $n];
        }
    }

    #[DataProvider('cases')]
    public function testProbe(?string $helper, int $n): void
    {
        $code = '';
        if ($helper === null) {
            for ($i = 1; $i <= $n; $i++) {
                $code .= "    \$form['k$i'] = \$value;\n";
            }
            $code = "<?php\n/** @psalm-taint-specialize */\nfunction build(string \$value, mixed \$form): void {\n"
                . $code . "    echo \$form['k$n'];\n}\nbuild((string) \$_GET['q'], []);\n";
        } else {
            for ($i = 1; $i <= $n; $i++) {
                $code .= <<<PHP

                    function page$i(string \$a, Str \$o): void {
                        echo html(\$a);
                        echo html(\$o);
                        \$t = new Str(Cfg::\$v);
                        echo html(\$t);
                        echo "<p>" . \$t . "</p>";
                        echo (string) \$o;
                    }

                    PHP;
            }
            $code = <<<PHP
                <?php
                /** @psalm-taint-specialize */
                final class Str {
                    public function __construct(private string \$s) {}

                    public function __toString(): string {
                        return html(\$this->s);
                    }
                }

                $helper

                final class Cfg {
                    public static string \$v = '';

                    public static function init(): void {
                        self::\$v = (string) \$_GET['v'];
                    }
                }
                PHP . $code;
        }
        $this->testConfig->throw_exception = false;
        $this->project_analyzer->setPhpVersion('8.0', 'tests');
        $file_path = self::$src_dir_path . 'somefile.php';
        $this->addFile($file_path, $code);
        $this->project_analyzer->trackTaintedInputs();
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $t = hrtime(true);
        $this->analyzeFile($file_path, new Context(), false);
        fprintf(
            STDERR,
            "PROBE %-50s peak %5d MB  %6.2f s  issues %d\n",
            $this->dataName(),
            (memory_get_peak_usage() - $before) >> 20,
            (hrtime(true) - $t) / 1e9,
            count(array_filter(IssueBuffer::getIssuesDataForFile($file_path), static fn($i) => str_starts_with($i->type, 'Tainted'))),
        );
        self::assertTrue(true);
    }
}

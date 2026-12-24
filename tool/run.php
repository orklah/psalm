<?php

declare(strict_types=1);

// php run.php <psalm> <sortie.jsonl> <part> <parts> [pas=1] : analyse les cas des providers, avec et sans réécriture.
// FORCE=8.5 dans l'environnement : prend seulement les cas d'avant PHP 8, analysés avec cette version, pour named et match.
// Reprend après le dernier cas écrit dans la sortie. Un cas sur <pas> est gardé (essai sur une petite partie).

namespace Rewrites;

use Closure;
use PHPUnit\Framework\SkippedTest;
use Psalm\Config;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClosureAnalyzer;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterFunctionLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFunctionLikeAnalysisEvent;
use Psalm\Tests\TaintTest;
use Psalm\Tests\TestCase;
use Psalm\Tests\UnusedCodeTest;
use RuntimeException;
use Throwable;

[, $psalm, $out, $part, $parts] = $argv;
$step = (int) ($argv[5] ?? 1);
$force = getenv('FORCE') ?: null;
$out = realpath(dirname($out)) . '/' . basename($out);
$tmp = dirname($out) . '/tmp-' . $part;
@mkdir($tmp);
chdir($psalm);
require 'tests/autoload.php';
require __DIR__ . '/rewrite.php';
define('__IS_TEST_ENV__', 1);
ini_set('memory_limit', '-1');
error_reporting(E_ALL & ~E_DEPRECATED);
gc_disable();
TestCase::setUpBeforeClass();

final class EndOfFunction implements AfterFunctionLikeAnalysisInterface
{
    /** @var array<string, array<string, true>> */
    public static array $vars = [];

    public static function afterStatementAnalysis(AfterFunctionLikeAnalysisEvent $event): ?bool
    {
        $name = $event->getStatementsSource() instanceof ClosureAnalyzer ? '{closure}'
            : ($event->getFunctionlikeStorage()->cased_name ?? '') . '@' . ($event->getContext()->self ?? '');
        $name = preg_replace('/_\w*somefile_php_\d+_\d+/', 'anonyme', $name);
        self::$vars[$name][json_encode(varTypes($event->getContext()), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)] = true;
        return null;
    }
}

function varTypes(Context $context): array
{
    $r = [];
    foreach ($context->vars_in_scope as $name => $type) {
        // seulement les variables simples : le reste est ce que Psalm retient d'un appel ou d'un élément
        if (!preg_match('/^\$(?!zz_|this$|_|argv$|argc$)\w+$/', $name)) {
            continue;
        }
        // les noms des fermetures et des classes anonymes contiennent leur position
        $r[$name] = preg_replace('/(somefile\S*?|closure|anonymous)[:_\-\d]*\d+/i', '$1', preg_replace('/_\w*somefile_php_\d+_\d+/', 'anonyme', $type->getId())) . ($type->possibly_undefined ? '?' : '');
    }
    ksort($r);
    return $r;
}

/** @return array{issues: array<string, int>, vars: array, fvars: array, lines: list<string>, maps: array} */
function analyse(string $class, string $kind, array $case, string $code): array
{
    return Closure::bind(static function () use ($class, $kind, $case, $code): array {
        $test = new $class($kind === 'Valid' ? 'testValidCode' : 'testInvalidCode');
        $ignored = $case['ignored'];
        $php = $case['php'];
        $test->setUp();
        $config = Config::getInstance();
        $config->throw_exception = false;
        $codebase = $test->project_analyzer->getCodebase();
        foreach ($ignored as $issue) {
            $config->setCustomErrorLevel($issue, Config::REPORT_SUPPRESS);
        }
        if (in_array($class, ['Psalm\Tests\PureAnnotationTest', 'Psalm\Tests\PureCallableTest', 'Psalm\Tests\ImmutableAnnotationTest'], true)) {
            $config->suggest_purity_annotations = true;
        }
        $test->project_analyzer->setPhpVersion($php, 'tests');
        $taint = $class === TaintTest::class;
        $file = TestCase::$src_dir_path . 'somefile.php';
        if ($taint) {
            $test->project_analyzer->trackTaintedInputs();
            foreach (TaintTest::IGNORE as $issue) {
                $config->setCustomErrorLevel($issue, Config::REPORT_SUPPRESS);
            }
            $codebase->config->initializePlugins($test->project_analyzer);
            $codebase->store_node_types = true;
        } else {
            $codebase->enterServerMode();
            $codebase->config->visitPreloadedStubFiles($codebase);
        }
        $config->eventDispatcher->registerClass(EndOfFunction::class);
        EndOfFunction::$vars = [];
        $test->addFile($file, $code);
        $context = new Context();
        $unused = $class === UnusedCodeTest::class;
        $test->analyzeFile($file, $context, !$taint && !$unused);
        if ($unused) {
            $test->project_analyzer->consolidateAnalyzedData();
            IssueBuffer::processUnusedSuppressions($codebase->file_provider);
        }
        $issues = $lines = [];
        foreach (IssueBuffer::getIssuesData() as $file_issues) {
            foreach ($file_issues as $i) {
                $issues[$i->type] = ($issues[$i->type] ?? 0) + 1;
                $lines[] = $i->type . ' ' . $i->line_from . ' ' . $i->message;
            }
        }
        ksort($issues);
        $fvars = [];
        foreach (EndOfFunction::$vars as $f => $v) {
            ksort($v);
            $fvars[$f] = array_keys($v);
        }
        ksort($fvars);
        return ['issues' => $issues, 'vars' => varTypes($context), 'fvars' => $fvars, 'lines' => $lines, 'maps' => $codebase->analyzer->getMapsForFile($file)];
    }, null, TestCase::class)();
}

function guarded(string $class, string $kind, array $case, string $code): array
{
    pcntl_alarm(60);
    try {
        return analyse($class, $kind, $case, $code);
    } catch (SkippedTest $e) {
        throw $e;
    } catch (Throwable $e) {
        return ['issues' => ['EXCEPTION ' . $e::class => 1], 'vars' => [], 'fvars' => [], 'lines' => [$e::class . ': ' . substr($e->getMessage(), 0, 400) . ' ' . basename($e->getFile()) . ':' . $e->getLine()], 'maps' => []];
    } finally {
        pcntl_alarm(0);
        Closure::bind(static function (): void { \Psalm\Internal\RuntimeCaches::clearAll(); }, null, TestCase::class)();
        gc_collect_cycles();
    }
}

/** Écart entre deux résultats, null si aucun */
function difference(array $a, array $b): ?array
{
    $d = [];
    foreach ($a['issues'] + $b['issues'] as $type => $_) {
        $n = ($b['issues'][$type] ?? 0) - ($a['issues'][$type] ?? 0);
        if ($n !== 0) {
            $d['issues'][$type] = $n;
        }
    }
    foreach ($a['vars'] + $b['vars'] as $v => $_) {
        if (($a['vars'][$v] ?? null) !== ($b['vars'][$v] ?? null)) {
            $d['vars'][$v] = [$a['vars'][$v] ?? null, $b['vars'][$v] ?? null];
        }
    }
    foreach ($a['fvars'] + $b['fvars'] as $f => $_) {
        if (($a['fvars'][$f] ?? null) !== ($b['fvars'][$f] ?? null)) {
            $d['fvars'][$f] = [$a['fvars'][$f] ?? null, $b['fvars'][$f] ?? null];
        }
    }
    return $d ?: null;
}

function lint(string $code): ?string
{
    global $tmp;
    file_put_contents("$tmp/lint.php", $code);
    exec(PHP_BINARY . ' -n -d display_errors=1 -d error_reporting=1 -l ' . escapeshellarg("$tmp/lint.php") . ' 2>&1', $o, $status);
    return $status === 0 ? null : implode(' ', array_filter($o, static fn(string $l): bool => !str_starts_with($l, 'Errors parsing')));
}

/** @return iterable<array{string, string, string, array}> */
function cases(): iterable
{
    $files = [];
    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator('tests', \FilesystemIterator::SKIP_DOTS)) as $f) {
        $files[] = str_replace('\\', '/', (string) $f);
    }
    sort($files);
    foreach ($files as $f) {
        if (!str_ends_with($f, 'Test.php') || str_contains($f, 'FileManipulation') || str_contains($f, 'DocumentationTest')
            || !preg_match('/function provider(Valid|Invalid)CodeParse/', $c = file_get_contents($f)) || !preg_match('/^namespace ([\w\\\\]+)/m', $c, $m)
        ) {
            continue;
        }
        $class = $m[1] . '\\' . basename($f, '.php');
        $r = new \ReflectionClass($class);
        if ($r->isAbstract()) {
            continue;
        }
        foreach (['Valid', 'Invalid'] as $kind) {
            if (!$r->hasMethod("provider{$kind}CodeParse") || (!$r->hasMethod("test{$kind}Code") && $class !== TaintTest::class)) {
                continue;
            }
            foreach ($class::{"provider{$kind}CodeParse"}() as $name => $case) {
                $p = array_values($case);
                $code = $p[0];
                if ($class === TaintTest::class) {
                    $php = $p[$kind === 'Valid' ? 1 : 2] ?? '8.0';
                    $ignored = [];
                } elseif ($class === UnusedCodeTest::class) {
                    $php = $kind === 'Valid' ? '8.0' : $p[3] ?? '7.4';
                    $ignored = $p[$kind === 'Valid' ? 1 : 2] ?? [];
                } else {
                    $php = $p[3] ?? (str_contains((string) $name, 'PHP81-') ? '8.1' : (str_contains((string) $name, 'PHP80-') ? '8.0' : '7.4'));
                    $ignored = $p[2] ?? [];
                }
                if (!str_contains((string) $name, 'SKIPPED-')) {
                    yield [$class, $kind, (string) $name, ['code' => $code, 'php' => $php, 'ignored' => $ignored]];
                }
            }
        }
    }
}

pcntl_async_signals(true);
pcntl_signal(SIGALRM, static fn() => throw new RuntimeException('trop long'));

$done = -1;
if (is_file($out)) {
    foreach (file($out) as $l) {
        $done = max($done, json_decode($l, true)['n'] ?? -1);
    }
}
$started = "$tmp/started";
if (is_file($started) && ($s = (int) file_get_contents($started)) > $done) {
    file_put_contents($out, json_encode(['n' => $s, 'status' => 'processus arrêté']) . "\n", FILE_APPEND);
    $done = $s;
}

$n = -1;
foreach (cases() as [$class, $kind, $name, $case]) {
    $n++;
    if ($n % $step !== 0 || intdiv($n, $step) % $parts !== (int) $part || $n <= $done) {
        continue;
    }
    if ($force !== null) {
        if (version_compare($case['php'], '8.0', '>=')) {
            continue;
        }
        $case['php'] = $force;
    }
    file_put_contents($started, (string) $n);
    $row = ['n' => $n, 'class' => substr($class, 12), 'kind' => $kind, 'name' => $name, 'php' => $case['php'], 'status' => 'ok'];
    try {
        try {
            $printed = printCode(parseCode($case['code']));
        } catch (\PhpParser\Error $e) {
            $row['status'] = 'ne se lit pas';
            continue;
        }
        if (($e = lint($printed)) !== null) {
            $row['status'] = 'refusé par php -l';
            continue;
        }
        $original = guarded($class, $kind, $case, $case['code']);
        $control = guarded($class, $kind, $case, $printed);
        if ($d = difference($original, $control)) {
            $row['control'] = $d;
            $row['original_code'] = $case['code'];
            $row['printed'] = $printed;
        }
        foreach (REWRITES as $kind_of => $_) {
            if ($force !== null && !in_array($kind_of, ['named', 'match'], true)) {
                continue;
            }
            // match et arguments nommés n'existent pas avant PHP 8
            if (in_array($kind_of, ['named', 'match'], true) && version_compare($case['php'], '8.0', '<')) {
                continue;
            }
            [$new, $sites] = rewrite($case['code'], $kind_of, $original['maps'], $case['php']);
            if (!$sites) {
                continue;
            }
            $r = ['sites' => count($sites), 'labels' => array_count_values($sites)];
            if (($e = lint($new)) !== null) {
                $r['lint'] = $e;
                $r['code'] = $new;
                $row['r'][$kind_of] = $r;
                continue;
            }
            $result = guarded($class, $kind, $case, $new);
            if ($n % 200 < $step) {
                $r['sample'] = $new;
                $row['printed'] = $printed;
            }
            if ($d = difference($control, $result)) {
                $again = guarded($class, $kind, $case, $printed);
                $r['stable'] = difference($control, $again) === null;
                $r['diff'] = $d;
                $r['code'] = $new;
                $r['before'] = $control['lines'];
                $r['after'] = $result['lines'];
                $row['printed'] = $printed;
                if (count($sites) > 1) {
                    foreach ($sites as $i => $label) {
                        if ($i >= 25 || count($r['alone'] ?? []) >= 6) {
                            break;
                        }
                        [$one] = rewrite($case['code'], $kind_of, $original['maps'], $case['php'], [$i => true]);
                        $res = guarded($class, $kind, $case, $one);
                        if ($d1 = difference($control, $res)) {
                            $r['alone'][] = ['site' => $i, 'label' => $label, 'diff' => $d1, 'code' => $one, 'after' => $res['lines']];
                        }
                    }
                } else {
                    $r['alone'][] = ['site' => 0, 'label' => $sites[0], 'diff' => $d];
                }
            }
            $row['r'][$kind_of] = $r;
        }
    } catch (SkippedTest) {
        $row['status'] = 'passé par setUp()';
    } catch (Throwable $e) {
        $row['status'] = 'erreur de l\'outil';
        $row['error'] = (string) $e;
    } finally {
        file_put_contents($out, json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND);
    }
}
echo "part $part: fini, $n cas en tout\n";

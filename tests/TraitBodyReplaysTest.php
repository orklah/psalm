<?php

declare(strict_types=1);

namespace Psalm\Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\Analyzer\InheritedBodySummaries;
use Psalm\Internal\Analyzer\TraitBodyReplays;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Union;

use function array_combine;
use function array_filter;
use function array_map;
use function getcwd;
use function preg_replace;
use function serialize;
use function sort;
use function str_replace;
use function str_starts_with;

use const DIRECTORY_SEPARATOR;

/**
 * The bodies of the traits of a library that aren't analyzed again for each class (see TraitBodyReplays) give the
 * same taint graph and the same issues
 */
final class TraitBodyReplaysTest extends TestCase
{
    #[Override]
    public function tearDown(): void
    {
        TraitBodyReplays::$is_enabled = true;
        parent::tearDown();
    }

    /**
     * @param array<string, string> $classes
     */
    #[DataProvider('provideClasses')]
    public function testSameGraph(string $library, array $classes, int $replay_count, int $issue_count): void
    {
        [$expected_graph, $expected_issues] = $this->analyzeClasses($library, $classes, false);
        $this->setUp();
        InheritedBodySummaries::$replay_count = 0;
        [$graph, $issues] = $this->analyzeClasses($library, $classes, true);

        self::assertSame($expected_issues, $issues);
        self::assertSame($expected_graph, $graph);
        self::assertSame($replay_count, InheritedBodySummaries::$replay_count);
        self::assertCount(
            $issue_count,
            array_filter($issues, static fn(string $issue): bool => str_starts_with($issue, 'TaintedHtml ')),
        );
    }

    /**
     * @param array<string, string> $classes
     */
    #[DataProvider('provideInheritedBodies')]
    public function testSameGraphOfInheritedBodies(array $classes, int $replay_count): void
    {
        [$expected_graph, $expected_issues] = $this->analyzeClasses('', $classes, false);
        $this->setUp();
        InheritedBodySummaries::$replay_count = 0;
        [$graph, $issues] = $this->analyzeClasses('', $classes, true);

        self::assertSame($expected_issues, $issues);
        self::assertSame($expected_graph, $graph);
        self::assertSame($replay_count, InheritedBodySummaries::$replay_count);
    }

    public function testPluginMayDependOnTheClass(): void
    {
        $hook = new class implements AfterExpressionAnalysisInterface {
            #[Override]
            public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
            {
                return null;
            }
        };
        InheritedBodySummaries::$replay_count = 0;
        [$library, $classes] = self::provideClasses()['properties'];
        $this->analyzeClasses($library, $classes, true, [$hook::class]);

        self::assertSame(0, InheritedBodySummaries::$replay_count);

        $this->setUp();
        $this->analyzeClasses('', self::provideInheritedBodies()['otherBodies'][0], true, [$hook::class]);

        self::assertSame(0, InheritedBodySummaries::$replay_count);
    }

    /**
     * @param array<string, string> $classes
     * @param list<class-string> $hooks
     * @return array{string, list<string>}
     */
    private function analyzeClasses(string $library, array $classes, bool $is_enabled, array $hooks = []): array
    {
        TraitBodyReplays::$is_enabled = $is_enabled;
        $config = $this->project_analyzer->getConfig();
        $config->throw_exception = false;
        $config->hide_external_errors = true;
        $codebase = $this->project_analyzer->getCodebase();
        $codebase->code_use_graph->record_edges = false;
        $codebase->infer_types_from_usage = true;
        $codebase->plugin_hooks = [...$codebase->plugin_hooks, ...$hooks];
        $root = (string) getcwd() . DIRECTORY_SEPARATOR;
        $this->addFile($root . 'library' . DIRECTORY_SEPARATOR . 'code.php', '<?php namespace Lib; ' . $library);
        $files = [];

        foreach ($classes as $name => $code) {
            $file = $root . 'src' . DIRECTORY_SEPARATOR . 'Replayed' . DIRECTORY_SEPARATOR . $name . '.php';
            $this->addFile($file, '<?php ' . (str_starts_with($code, 'namespace ') ? '' : 'namespace App; ') . $code);
            $files[$file] = $file;
        }

        $this->project_analyzer->trackTaintedInputs();
        $graph = $codebase->taint_flow_graph;
        self::assertNotNull($graph);
        $graph->keep_edges = true;
        $codebase->addFilesToAnalyze($files);
        $codebase->scanFiles();
        $codebase->config->visitStubFiles($codebase);
        $codebase->analyzer->analyzeFiles($this->project_analyzer, 1, false);

        $issues = [];

        foreach (IssueBuffer::getIssuesData() as $issues_of_file) {
            foreach ($issues_of_file as $issue) {
                $issues[] = $issue->type . ' ' . $issue->file_name . ':' . $issue->line_from . ' ' . $issue->message
                    . ' ' . serialize($issue->taint_trace);
            }
        }

        sort($issues);

        return [
            serialize($graph) . serialize(array_map(
                static fn(array $info): array => [...$info, 'location' => $info['location']->getHash()],
                $codebase->code_use_graph->getMutationInfo(),
            )) . serialize(array_map(
                static fn(array $types): array => array_map(static fn(Union $type): string => $type->getId(), $types),
                $codebase->analyzer->getPossibleMethodParamTypes(),
            )),
            $issues,
        ];
    }

    /**
     * @return array<string, array{string, array<string, string>, int, int}>
     */
    public static function provideClasses(): array
    {
        $trait = 'trait Holds {
            /** @var mixed */ private $held = "";
            /** @param mixed $value */ public function hold($value): static { $this->held = $value; return $this; }
            /** @return mixed */ public function held() { return $this->filter($this->held); }
            /** @param mixed $value @return mixed */ protected function filter($value) { return $value; }
        }';
        $class = static fn(string $name, string $body = '', string $head = ''): string => "final class $name $head {
            use \\Lib\\Holds;
            $body
            public function run(): void { \$this->hold(\$_GET['$name']); echo \$this->held(); }
        }";
        $classes = static fn(string ...$names): array => array_map($class, array_combine($names, $names));

        return [
            'properties' => [$trait, $classes('One', 'Two', 'Three', 'Four'), 9, 4],
            'aClassOverridesACalledMethod' => [
                $trait,
                $classes('One', 'Two', 'Three') + [
                    'Four' => $class('Four', '/** @param mixed $value */
                        protected function filter($value) { return (int) $value; }'),
                ],
                7,
                3,
            ],
            'aClosureReadsAPropertyOfTheTrait' => [
                'trait Holds {
                    /** @var mixed */ private $held = "";
                    /** @param mixed $value */ public function hold($value): void {
                        (function () use ($value): void { $this->held = $value; })();
                    }
                    /** @return mixed */ public function held() { return (fn() => $this->held)(); }
                }',
                [
                    'One' => $class('One', 'public string $own = "";'),
                    'Two' => $class('Two', 'public string $own = "";'),
                    'Three' => $class('Three', 'public int $other = 0;'),
                    'Four' => $class('Four', 'public readonly string $own;
                        public function __construct() { $this->own = "a"; }'),
                ],
                6,
                4,
            ],
            'aClassHasASubclass' => [
                $trait,
                $classes('One', 'Two', 'Three') + [
                    'Four' => str_replace('final ', '', $class('Four')) . 'class Child extends Four {
                        /** @param mixed $value */
                        protected function filter($value) { return "a"; }
                    }',
                ],
                6,
                4,
            ],
            'theLibraryNamesAClass' => [
                'trait Holds {
                    /** @param mixed $value */ public function hold($value): void {
                        if ($this instanceof \App\Four) { echo "a"; } else { $this->held = $value; }
                    }
                    /** @var mixed */ private $held = "";
                    /** @return mixed */ public function held() { return $this->held; }
                }',
                $classes('One', 'Two', 'Three', 'Four'),
                4,
                4,
            ],
            'aClassImplementsAnInterface' => [
                'interface Trusted {} trait Holds {
                    /** @var mixed */ private $held = "";
                    /** @param mixed $value */ public function hold($value): void {
                        if ($this instanceof Trusted) { return; }
                        $this->held = $value;
                    }
                    /** @return mixed */ public function held() { return $this->held; }
                }',
                $classes('One', 'Two', 'Three') + ['Four' => $class('Four', '', 'implements \Lib\Trusted')],
                5,
                4,
            ],
            'theBodyReadsAllProperties' => [
                'trait Holds {
                    /** @param mixed $value */ public function hold($value): void {}
                    /** @return mixed */ public function held() { return implode(",", get_object_vars($this)); }
                }',
                $classes('One', 'Two', 'Three') + [
                    'Four' => $class('Four', 'private string $own = ""; public function set(): void {
                        $this->own = (string) $_GET["own"];
                    }'),
                ],
                3,
                1,
            ],
            'theBodyReadsAnyProperty' => [
                'trait Holds {
                    public string $name = "a";
                    /** @param mixed $value */ public function hold($value): void {}
                    /** @return mixed */ public function held() { return $this->{$this->name}; }
                }',
                $classes('One', 'Two', 'Three') + [
                    'Four' => $class('Four', 'public string $own = ""; public function set(): void {
                        $this->own = (string) $_GET["own"];
                    }'),
                ],
                3,
                1,
            ],
            'aClassHasTheConstantTheBodyReads' => [
                'trait Holds {
                    /** @var mixed */ private $held = "";
                    /** @param mixed $value */ public function hold($value): void {
                        if (static::KIND === "a") { $this->held = $value; }
                    }
                    /** @return mixed */ public function held() { return $this->held; }
                }
                abstract class Base { public const KIND = "a"; }',
                [
                    'One' => $class('One', '', 'extends \Lib\Base'),
                    'Two' => $class('Two', '', 'extends \Lib\Base'),
                    'Three' => $class('Three', '', 'extends \Lib\Base'),
                    'Four' => $class('Four', 'public const KIND = "b";', 'extends \Lib\Base'),
                ],
                3,
                4,
            ],
            'theBodyCreatesObjects' => [
                'trait Holds {
                    /** @param mixed $value */ public function hold($value): static { return new static($value); }
                    /** @return mixed */ public function held() { return ""; }
                }',
                $classes('One', 'Two', 'Three') + [
                    'Four' => $class('Four', '/** @param mixed $value */ public function __construct($value = "") {
                        echo $value;
                    }'),
                ],
                5,
                1,
            ],
            'templates' => [
                '/** @template T */ trait Holds {
                    /** @var T|null */ private $held = null;
                    /** @param T $value */ public function hold($value): void { $this->held = $value; }
                    /** @return T|null */ public function held() { return $this->held; }
                }',
                array_map(
                    static fn(string $code): string => $code,
                    [
                        'One' => str_replace('use \\', '/** @use \Lib\Holds<string> */ use \\', $class('One')),
                        'Two' => str_replace('use \\', '/** @use \Lib\Holds<string> */ use \\', $class('Two')),
                        'Three' => str_replace('use \\', '/** @use \Lib\Holds<string> */ use \\', $class('Three')),
                        'Four' => str_replace('use \\', '/** @use \Lib\Holds<int> */ use \\', $class('Four')),
                    ],
                ),
                4,
                3,
            ],
            'propertyTag' => [
                'trait Holds {
                    /** @param mixed $value */ public function hold($value): void { $this->held = $value; }
                    /** @return mixed */ public function held() { return $this->held; }
                }
                /** @property mixed $held */ abstract class Base {
                    public function __set(string $name, mixed $value): void {}
                    public function __get(string $name): mixed { return ""; }
                }',
                [
                    'One' => $class('One', '', 'extends \Lib\Base'),
                    'Two' => $class('Two', '', 'extends \Lib\Base'),
                    'Three' => $class('Three', '', 'extends \Lib\Base'),
                    'Four' => '/** @property int $held */ ' . $class('Four', '', 'extends \Lib\Base'),
                ],
                0,
                3,
            ],
        ];
    }

    /**
     * Four classes inherit a method that a tainted value is given to on each; in the first cases its body names one of
     * them, T, which is each of them in turn
     *
     * @return array<string, array{array<string, string>, int}>
     */
    public static function provideInheritedBodies(): array
    {
        $bodies = [
            'staticProperty' => ['T::$last = $v;', 16],
            'staticCall' => ['T::keep($v);', 16],
            'typeOfCalledMethod' => ['$this->make()->put($v);', 23],
            'new' => ['(new T)->put($v);', 18],
            'typeOfFunction' => ['make()->put($v);', 18],
            'dispatch' => ['other()->put($v);', 18],
            'classString' => ['$c = "App\\\\InT\\\\T"; $c::keep($v);', 16],
            'typeOfProperty' => ['$this->peer->put($v);', 19],
            'classConstant' => ['foreach ([T::class] as $c) { $c::keep($v); }', 16],
            'instanceofOther' => ['$o = other(); if ($o instanceof T) { $o->put($v); }', 18],
            'instanceofThis' => ['if ($this instanceof T) { echo $v; } else { $this->text = $v; }', 21],
            'variableOfClass' => ['$name = get_class(make()); if ($this::class === $name) { echo $v; }', 19],
            'removedKey' => [
                '$a = ["k" => $v, "l" => $this->text]; unset($a["l"]); $this->text = implode("", $a);',
                24,
            ],
            'callable' => ['array_map([T::class, "keep"], [$v]);', 16],
            'propertyOfOther' => ['$o = make(); $o->own = $v; echo $o->own;', 21],
            'parameter' => ['take(make(), $v);', 23],
            'otherBodies' => ['$this->store($v); echo $this->get();', 32],
            'recursion' => ['if (rand()) { $this->run($v . $this->text); } $this->text = $v; $this->store($v);', 32],
            'allProperties' => ['$this->text = $v; echo implode("", get_object_vars($this));', 16],
            'untypedParameters' => ['$this->guess($v . '.'\'a\''.'); $this->guess(12);', 32],
            'untypedParameterOfTheClass' => ['$this->guess($v); $this->guess($this);', 24],
            'newStatic' => ['$o = new static; $o->store($v); echo $o->get();', 16],
            'overriddenMethod' => ['$this->put($v);', 26],
            'fluentCalls' => ['$this->fluent()->put($v);', 34],
            'callableOfThis' => ['array_map([$this, "put"], [$v]);', 26],
            'callableOfStatic' => ['array_map([static::class, "keep"], [$v]);', 16],
            'firstClassCallable' => ['$f = $this->put(...); $f($v);', 21],
            'givenAway' => ['give($this, $v);', 24],
            'closure' => ['$f = function (string $w): void { $this->text = $w; }; $f($v);', 24],
        ];
        // the declaration of T, its members, what is before and after it, and the members of the others
        $declarations = [
            'interface' => ['if ($this instanceof Shown) { echo $v; }', 21, ' implements Shown', ''],
            'redeclaredProperty' => [
                'if ($this->peer instanceof Alpha) { $this->peer->put($v); }',
                21,
                '',
                'protected T $peer;',
            ],
            'promotedProperty' => [
                '$this->own = $v;',
                18,
                '',
                'public function __construct(public string $own = "") { parent::__construct($own); }',
                '',
                '',
                'public function __construct(string $own = "", public string $other = "") { parent::__construct($own); }',
            ],
            'specializedInstances' => ['$this->text = $v;', 14, '', '', '/** @psalm-taint-specialize */'],
            'intermediateParents' => [
                '$this->text = $v; echo $this->text;',
                0,
                '',
                '',
                '',
                '',
                '',
                ['Gamma' => 'Middle', 'Delta' => 'OtherMiddle'],
                'abstract class Middle extends Base {} abstract class OtherMiddle extends Base {}',
            ],
            'subclassesOfAll' => ['$this->store($v);', 28, '', '', '', '', '', [], '', [
                'Alpha' => 'class ChildOfAlpha extends Alpha {}',
                'Beta' => 'class ChildOfBeta extends Beta {}',
                'Gamma' => 'class ChildOfGamma extends Gamma {} class GrandchildOfGamma extends ChildOfGamma {
                    public function store(string $v): void { echo $v; }
                }',
                'Delta' => 'class ChildOfDelta extends Delta {}',
            ]],
            'subclass' => ['$this->store($v);', 19, '', '', '', 'class Child extends T {
                public function store(string $v): void { echo $v; }
            }'],
        ];
        $cases = [];

        foreach ($bodies + $declarations as $name => $case) {
            [$body, $replay_count] = $case;
            $files = [];

            foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $named) {
                $codes = ['Base' => 'namespace App\InT {
                    class Base {
                        protected string $text = "";
                        protected T $peer;
                        public function __construct(public string $own = "") {}
                        protected function make(): T { return make(); }
                        public function run(string $v): void { ' . $body . ' }
                        public function get(): string { return $this->text; }
                        public function store(string $v): void { $this->text .= $v; }
                        public function put(string $v): void {}
                        public function fluent(): static { return $this; }
                        public static function keep(string $v): void {}
                        public function guess($v): void { $this->own = is_string($v) ? $v : ""; }
                    }
                    interface Shown {}
                    ' . ($case[8] ?? '') . '
                    function make(): T { return new T; }
                    function other(): Base { return rand() ? new Alpha : new Gamma; }
                    function take(T $o, string $v): void { $o->put($v); }
                    function give(Base $o, string $v): void { $o->put($v); }
                '];

                foreach (['Alpha', 'Beta', 'Gamma', 'Delta'] as $class) {
                    $is_named = $class === $named;
                    $codes[$class] = 'namespace App\InT { ' . ($is_named ? $case[4] ?? '' : '') . " class $class extends " . ($case[7][$class] ?? 'Base')
                        . ($is_named ? $case[2] ?? '' : '') . " {
                        " . ($is_named ? $case[3] ?? '' : $case[6] ?? '') . "
                        public static string \$last = '';
                        public static function keep(string \$v): void { " . ($class === $named ? 'echo $v;' : '') . '}
                        ' . ($class === $named ? 'public function put(string $v): void { echo $v; }' : '') . "
                    }
                    (new $class)->run((string) \$_GET['$class']);
                    echo (new $class)->get();
                    " . ($is_named ? $case[5] ?? '' : '') . ($case[9][$class] ?? '');
                }

                foreach ($codes as $file => $code) {
                    $files[$named . $file] = (string) preg_replace(
                        '/\bT\b/',
                        $named,
                        str_replace('InT', "In$named", $code),
                    ) . '}';
                }
            }

            $cases[$name] = [$files, $replay_count];
        }

        return $cases;
    }
}

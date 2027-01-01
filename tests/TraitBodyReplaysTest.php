<?php

declare(strict_types=1);

namespace Psalm\Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Internal\Analyzer\TraitBodyReplays;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Progress\VoidProgress;
use Psalm\Type\Union;

use function array_combine;
use function array_filter;
use function array_map;
use function getcwd;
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
        TraitBodyReplays::$replay_count = 0;
        [$graph, $issues] = $this->analyzeClasses($library, $classes, true);

        self::assertSame($expected_issues, $issues);
        self::assertSame($expected_graph, $graph);
        self::assertSame($replay_count, TraitBodyReplays::$replay_count);
        self::assertCount(
            $issue_count,
            array_filter($issues, static fn(string $issue): bool => str_starts_with($issue, 'TaintedHtml ')),
        );
    }

    public function testSameUsesOfTheCode(): void
    {
        $library = 'trait Calls {
            /** @var mixed */ private $held = "";
            /** @param mixed $value @param mixed $unused */
            public function hold($value, $unused = null): void { $this->held = $value; $value->called(); }
            public function show(): void { echo $this->held; $this->hook(); new \App\Used(); }
            protected function hook(): void {}
        }';
        $class = static fn(string $name, string $body = ''): string => "final class $name {
            use \\Lib\\Calls; $body public function run(): void { \$this->hold(\$_GET['$name']); \$this->show(); }
        }";
        $classes = [
            'Used' => 'class Used { public function called(): void {} public function never(): void {} }',
            'One' => $class('One'),
            'Two' => $class('Two'),
            'Three' => $class('Three'),
            'Four' => $class('Four'),
            'Hooked' => $class('Hooked', 'protected function hook(): void { echo 1; }'),
        ];
        [$expected_uses, $expected_issues] = $this->analyzeClasses($library, $classes, false, [], true);
        $this->setUp();
        TraitBodyReplays::$replay_count = 0;
        [$uses, $issues] = $this->analyzeClasses($library, $classes, true, [], true);

        self::assertSame($expected_issues, $issues);
        self::assertSame($expected_uses, $uses);
        self::assertSame(10, TraitBodyReplays::$replay_count);
    }

    /**
     * The body of the inherited method is analyzed again only for the class having the property it reads
     */
    public function testInheritedBodyIsAnalyzedOnlyForTheClassTellingMore(): void
    {
        $class = static fn(string $name, string $body): string => "final class $name extends Base { use \\App\\Shows;
            $body }";
        $run = '/** @var mixed */ protected $own = "";
            public function run(): void { $this->own = $_GET["a"]; $this->show(); }';
        $classes = [
            'Base' => 'abstract class Base { protected function emit(): void { echo $this->own; } }',
            'Shows' => 'trait Shows { public function show(): void { $this->emit(); } }',
            'One' => $class('One', 'public function run(): void { $this->show(); }'),
            'Two' => $class('Two', 'public function run(): void { $this->show(); }'),
            'Three' => $class('Three', $run),
        ];
        [, $expected_issues] = $this->analyzeClasses('', $classes, false);
        $this->setUp();
        TraitBodyReplays::$replay_count = 0;
        [, $issues] = $this->analyzeClasses('', $classes, true);

        self::assertSame($expected_issues, $issues);
        self::assertSame(1, TraitBodyReplays::$replay_count);
        self::assertCount(
            1,
            array_filter($issues, static fn(string $issue): bool => str_starts_with($issue, 'TaintedHtml ')),
        );
    }

    /**
     * The nodes are the same, in another order: the bodies of the inherited methods are analyzed first
     */
    public function testInheritedBodiesAreAnalyzedForEachClass(): void
    {
        $classes = [
            'Base' => 'abstract class Base {
                /** @var mixed */ protected $kept = "";
                /** @param mixed $value */ protected function keep($value): void { $this->kept = $value; }
                /** @return mixed */ protected function kept() { return $this->kept; }
            }',
            'Holds' => 'trait Holds {
                /** @param mixed $value */ public function hold($value): void { $this->keep($value); }
                public function show(): void { echo $this->kept(); }
            }',
            'One' => 'final class One extends Base { use \App\Holds;
                public function run(): void { $this->hold($_GET["One"]); $this->show(); } }',
            'Two' => 'final class Two extends Base { use \App\Holds;
                public function run(): void { $this->hold("safe"); $this->show(); } }',
            'Three' => 'final class Three extends Base { use \App\Holds;
                public function run(): void { $this->hold($_GET["Three"]); $this->show(); } }',
        ];
        [, $expected_issues] = $this->analyzeClasses('', $classes, false);
        $this->setUp();
        TraitBodyReplays::$replay_count = 0;
        [, $issues] = $this->analyzeClasses('', $classes, true);

        self::assertSame($expected_issues, $issues);
        self::assertSame(4, TraitBodyReplays::$replay_count);
        self::assertCount(
            1,
            array_filter($issues, static fn(string $issue): bool => str_starts_with($issue, 'TaintedHtml ')),
        );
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
        TraitBodyReplays::$replay_count = 0;
        [$library, $classes] = self::provideClasses()['properties'];
        $this->analyzeClasses($library, $classes, true, [$hook::class]);

        self::assertSame(0, TraitBodyReplays::$replay_count);
    }

    /**
     * @param array<string, string> $classes
     * @param list<class-string> $hooks
     * @return array{string, list<string>}
     */
    private function analyzeClasses(
        string $library,
        array $classes,
        bool $is_enabled,
        array $hooks = [],
        bool $find_unused_code = false,
    ): array {
        TraitBodyReplays::$is_enabled = $is_enabled;
        $config = $this->project_analyzer->getConfig();
        $config->throw_exception = false;
        $config->hide_external_errors = true;
        $codebase = $this->project_analyzer->getCodebase();
        $codebase->code_use_graph->record_edges = $find_unused_code;

        if ($find_unused_code) {
            $codebase->reportUnusedCode();
            $codebase->file_reference_provider->setMethodParamUses([]);
        }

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
        $uses = '';

        if ($find_unused_code) {
            $uses = serialize([
                $codebase->code_use_graph->getCacheData()['edges'],
                $codebase->code_use_graph->getCacheData()['node_files'],
                $codebase->analyzer->getMixedMemberNames(),
                $codebase->file_reference_provider->getAllMethodParamUses(),
            ]);
            $codebase->classlikes->consolidateAnalyzedData($codebase->methods, new VoidProgress(), true);
        }

        $issues = [];

        foreach (IssueBuffer::getIssuesData() as $issues_of_file) {
            foreach ($issues_of_file as $issue) {
                $issues[] = $issue->type . ' ' . $issue->file_name . ':' . $issue->line_from . ' ' . $issue->message
                    . ' ' . serialize($issue->taint_trace);
            }
        }

        sort($issues);

        return [
            $uses . serialize($graph) . serialize(array_map(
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
        $user = static fn(string $name, string $body): string => "final class $name {
            use \\App\\Holds;
            protected function name(): string { $body }
            public function run(): void { \$this->hold((string) \$_GET['$name']); echo \$this->held(); \$this->show(); }
        }";
        $classes = static fn(string ...$names): array => array_map($class, array_combine($names, $names));

        return [
            'properties' => [$trait, $classes('One', 'Two', 'Three', 'Four'), 9, 4],
            'traitOfTheProject' => [
                '',
                [
                    'Holds' => 'trait Holds {
                        private string $held = "";
                        public function hold(string $value): void { $this->held = $value; if ($value === 5) { echo 1; } }
                        public function held(): string { $this->missing(); return $this->name() . $this->held; }
                        public function show(): void { echo $this->name(); echo $unknown; }
                        abstract protected function name(): string;
                    }',
                    'One' => $user('One', 'return "a";'),
                    'Two' => $user('Two', 'return (string) $_GET["name"];'),
                    'Three' => $user('Three', 'return "c";'),
                    'Four' => str_replace('final ', '', $user('Four', 'return "d";')) . 'class Child extends Four {
                        protected function name(): string { return (string) $_GET["child"]; }
                    }',
                ],
                6,
                6,
            ],
            'aClassHasAnInterfaceDocumentingTheMethod' => [
                '',
                [
                    'Lists' => 'interface Lists { /** @return list<string> */ public function all(); }',
                    'Holds' => 'trait Holds {
                        public function all() { return [$this->one()]; }
                        private function one(): string { return (string) $_GET["a"]; }
                    }',
                    'One' => 'final class One { use \App\Holds; }',
                    'Two' => 'final class Two implements \App\Lists { use \App\Holds; }',
                    'Zero' => 'final class Zero { use \App\Holds; }',
                ],
                3,
                0,
            ],
            'theBodyCallsTheParent' => [
                'abstract class Echoes { /** @param mixed $value */ public function hold($value): void { echo $value; } }
                abstract class Ignores { /** @param mixed $value */ public function hold($value): void {} }',
                [
                    'Holds' => 'trait Holds {
                        /** @param mixed $value */ public function hold($value): void { parent::hold($value); }
                    }',
                    'One' => 'final class One extends \Lib\Echoes { use \App\Holds;
                        public function run(): void { $this->hold($_GET["One"]); } }',
                    'Two' => 'final class Two extends \Lib\Ignores { use \App\Holds;
                        public function run(): void { $this->hold($_GET["Two"]); } }',
                    'Three' => 'final class Three extends \Lib\Echoes { use \App\Holds;
                        public function run(): void { $this->hold($_GET["Three"]); } }',
                ],
                1,
                0,
            ],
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
            'classesHaveOtherParents' => [
                'trait Holds {
                    /** @var mixed */ protected $held = "";
                    /** @param mixed $value */ public function hold($value): void { $this->held = $value; $this->own = $value; }
                    /** @return mixed */ public function held() { return $this->held . $this->own; }
                }
                abstract class Base { /** @var mixed */ public $own = ""; }
                abstract class Middle extends Base {}
                abstract class OtherMiddle extends Base {}',
                [
                    'One' => $class('One', '', 'extends \Lib\Base'),
                    'Two' => $class('Two', '', 'extends \Lib\Base'),
                    'Three' => $class('Three', '', 'extends \Lib\Base'),
                    'Four' => $class('Four', '', 'extends \Lib\Middle'),
                    'Five' => $class('Five', '', 'extends \Lib\OtherMiddle'),
                ],
                4,
                5,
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
                5,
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
                4,
                3,
            ],
        ];
    }
}

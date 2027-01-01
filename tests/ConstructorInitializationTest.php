<?php

declare(strict_types=1);

namespace Psalm\Tests;

use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Psalm\Config;
use Psalm\Context;
use Psalm\IssueBuffer;

use function array_intersect;
use function array_values;
use function explode;
use function sort;

/**
 * Which properties the constructor leaves unset, whether the initialisation pass or its shortcut
 * (ConstructorInterpreter) tells it
 */
final class ConstructorInitializationTest extends TestCase
{
    #[Override]
    public function setUp(): void
    {
        parent::setUp();

        Config::getInstance()->throw_exception = false;
        $this->project_analyzer->setPhpVersion('8.4', 'tests');
    }

    /**
     * @param list<string> $not_set each class and property of the PropertyNotSetInConstructor issues
     */
    #[DataProvider('providerNotSet')]
    public function testReportedProperties(string $code, array $not_set): void
    {
        $file_path = self::$src_dir_path . 'somefile.php';
        $this->addFile($file_path, $code);
        $this->analyzeFile($file_path, new Context());

        $reported = [];

        foreach (IssueBuffer::getIssuesDataForFile($file_path) as $issue) {
            if ($issue->type === 'PropertyNotSetInConstructor') {
                $reported[] = explode(" ", $issue->message)[1];
            }
        }

        sort($reported);
        sort($not_set);
        self::assertSame($not_set, $reported);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function providerNotSet(): iterable
    {
        yield 'childrenOfAConstructorThatSetsUnderConditions' => [
            '<?php
                interface Marker {}
                abstract class Base {
                    protected int $p;
                    protected string $q;
                    protected int $r;
                    protected int $s;
                    public function __construct(int $x) {
                        if ($x > 0) { $this->p = 1; }
                        try { $this->q = (string) random_int(0, 1); } catch (Exception $e) { $this->q = ""; }
                        if ($this instanceof Marker) { $this->r = 1; }
                        $this->boot($x);
                    }
                    protected function boot(int $x): void {
                        if ($x) { $this->s = 1; } else { $this->s = 2; }
                    }
                }
                class A1 extends Base {}
                class A2 extends Base {}
                class M1 extends Base implements Marker {}
                class M2 extends Base implements Marker {}
                class O1 extends Base { protected function boot(int $x): void {} }
                class O2 extends Base { protected function boot(int $x): void {} }
                class P1 extends Base { private string $own; }
                class P2 extends Base { private string $own; }
                class D1 extends Base { protected int $p = 4; }
                class R1 extends Base { protected int $p; }
                class W1 extends Base {
                    public function __construct() { $this->p = 1; parent::__construct(3); }
                }
                class W2 extends Base {
                    public function __construct() { parent::__construct(3); $this->p = 1; }
                }
                class W3 extends Base {
                    public function __construct(int $x) { if ($x) { parent::__construct(3); } }
                }
                class C1 extends W2 {}
                class C2 extends W3 {}',
            [
                'Base::$p', 'Base::$r',
                'A1::$p', 'A1::$r', 'A2::$p', 'A2::$r',
                // `$this instanceof Marker` is not followed
                'M1::$p', 'M1::$r', 'M2::$p', 'M2::$r',
                'O1::$p', 'O1::$r', 'O1::$s', 'O2::$p', 'O2::$r', 'O2::$s',
                'P1::$own', 'P1::$p', 'P1::$r', 'P1::$s', 'P2::$own', 'P2::$p', 'P2::$r', 'P2::$s',
                'D1::$r', 'R1::$p', 'R1::$r',
                'W1::$r', 'W2::$r', 'W3::$p', 'W3::$q', 'W3::$r', 'W3::$s',
                'C1::$r', 'C2::$p', 'C2::$q', 'C2::$r', 'C2::$s',
            ],
        ];
        yield 'aMethodThatSetsIsFollowedInSomeChildrenOnly' => [
            '<?php
                class Base {
                    protected int $p;
                    public function __construct(int $x) {
                        if ($x) { $this->p = 1; }
                        $this->boot();
                    }
                    public function boot(): void { $this->p = 2; }
                }
                class A1 extends Base { private int $own; }
                class A2 extends Base {}
                final class A3 extends Base { private int $own; }
                class A4 extends Base { private int $own; }',
            ['A1::$own', 'A1::$p', 'A3::$own', 'A3::$p', 'A4::$own', 'A4::$p'],
        ];
        yield 'aDefaultValueOfOneChild' => [
            '<?php
                abstract class Base {
                    public function __construct(array $values) {
                        foreach ($values as $key => $value) { $this->$key = $value; }
                    }
                }
                abstract class Middle extends Base { protected bool $status = true; }
                class A1 extends Middle { protected string $name; }
                class A2 extends Middle { protected bool $status; }
                class A3 extends Middle { protected bool $status; }',
            ['A1::$name', 'A2::$status', 'A3::$status'],
        ];
        yield 'dynamicWrites' => [
            '<?php
                class ByName { public int $p; public function __construct() { $k = "p"; $this->$k = 1; } }
                class ByUnknownName {
                    public int $p;
                    /** @param array<string, int> $values */
                    public function __construct(array $values) { foreach ($values as $k => $v) { $this->$k = $v; } }
                }',
            // the types would tell the name
            ['ByName::$p', 'ByUnknownName::$p'],
        ];
        yield 'privatePropertiesOfTheSameName' => [
            '<?php
                class Base {
                    private int $z;
                    public function __construct() { $this->z = 1; }
                    public function z(): int { return $this->z; }
                }
                class A1 extends Base { private int $z; public function a(): int { return $this->z; } }
                class A2 extends Base { protected int $z; }
                class A3 extends Base {}',
            ['A1::$z'],
        ];
        yield 'branches' => [
            '<?php
                enum E { case A; case B; }
                class IfWithoutElse { public int $p; public function __construct(int $x) { if ($x) { $this->p = 1; } } }
                class EarlyReturn {
                    public int $p;
                    public function __construct(int $x) { if ($x) { return; } $this->p = 1; }
                }
                class EveryReturn {
                    public int $p;
                    public function __construct(int $x) { if ($x) { $this->p = 2; return; } $this->p = 1; }
                }
                class ThrowsElse {
                    public int $p;
                    public function __construct(int $x) { if ($x) { $this->p = 1; } else { throw new Exception(); } }
                }
                class EveryCase {
                    public int $p;
                    public function __construct(E $e) {
                        if ($e === E::A) { $this->p = 1; } elseif ($e === E::B) { $this->p = 2; }
                    }
                }
                class AlwaysTrue {
                    public int $p;
                    public function __construct() { $z = 5; if ($z === 5) { $this->p = 1; } }
                }
                class SwitchDefault {
                    public int $p;
                    public function __construct(int $x) {
                        switch ($x) { case 1: $this->p = 1; break; default: $this->p = 2; }
                    }
                }
                class SwitchWithoutDefault {
                    public int $p;
                    public function __construct(int $x) { switch ($x) { case 1: $this->p = 1; break; } }
                }
                class LoopOverUnknown {
                    public int $p;
                    /** @param list<int> $l */
                    public function __construct(array $l) { foreach ($l as $v) { $this->p = $v; } }
                }
                class Finally_ {
                    public int $p;
                    public function __construct() { try { echo random_int(1, 2); } finally { $this->p = 1; } }
                }
                class CatchWithout {
                    public int $p;
                    public function __construct() {
                        try { $this->p = random_int(1, 2); } catch (Exception $e) { echo 1; }
                    }
                }',
            [
                // the types would tell that these two set it
                'AlwaysTrue::$p', 'EveryCase::$p',
                'IfWithoutElse::$p', 'EarlyReturn::$p', 'SwitchWithoutDefault::$p', 'LoopOverUnknown::$p',
                'CatchWithout::$p',
            ],
        ];
        yield 'callsThatNeverReturn' => [
            '<?php
                function stop(): never { exit; }
                class Util {
                    public static function stop(): never { exit; }
                    public function halt(): never { exit; }
                }
                class A1 { public int $p; public function __construct(int $x) { if ($x) { $this->p = 1; } else { stop(); } } }
                class A2 {
                    public int $p;
                    public function __construct(int $x) { if ($x) { $this->p = 1; } else { Util::stop(); } }
                }
                class A3 {
                    public int $p;
                    public function __construct(int $x, Util $u) { if ($x) { $this->p = 1; } else { $u->halt(); } }
                }
                class A4 {
                    public int $p;
                    public function __construct(int $x) { if ($x) { $this->p = 1; } else { $this->fail(); } }
                    private function fail(): void { throw new Exception(); }
                }',
            // the types would tell that A3 calls a method that never returns
            ['A3::$p'],
        ];
        yield 'waysToCallAMethodOfThis' => [
            '<?php
                class SelfCall { public int $p; public function __construct() { self::set(); } private function set(): void { $this->p = 1; } }
                class CallableCall { public int $p; public function __construct() { [$this, "set"](); } private function set(): void { $this->p = 1; } }
                class UserFuncCall { public int $p; public function __construct() { call_user_func([$this, "set"]); } private function set(): void { $this->p = 1; } }
                class OtherCase { public int $p; public function __construct() { $this->SET(); } private function set(): void { $this->p = 1; } }
                class FirstClassCallable { public int $p; public function __construct() { $f = $this->set(...); } private function set(): void { $this->p = 1; } }
                class InClosure { public int $p; public function __construct() { $f = function (): void { $this->p = 1; }; $f(); } }
                trait T { private function setInTrait(): void { $this->p = 1; } public function setInPublic(): void { $this->p = 1; } }
                class ByTrait { use T; public int $p; public function __construct() { $this->setInTrait(); } }
                class ByAlias { use T { setInTrait as other; } public int $p; public function __construct() { $this->other(); } }',
            ['InClosure::$p'],
        ];
        yield 'conditionsOnTheProperty' => [
            '<?php
                class InTernary { public int $p; public function __construct() { echo isset($this->p) ? 1 : 2; } }
                class CoalesceAssign { public int $p; public function __construct() { $this->p ??= 1; } }
                class AssignOp { public string $p; public function __construct() { $this->p = ""; $this->p .= "a"; } }
                class Destructured { public int $p; public int $q; public function __construct() { [$this->p, $this->q] = [1, 2]; } }
                class Unset_ { public int $p; public function __construct() { $this->p = 1; unset($this->p); } }
                class NullCheck {
                    public int $p;
                    public function __construct() { $this->init(); }
                    private function init(): void { if (null === $this->p) { $this->p = 1; } }
                }
                class NullCheckWithout { private int $p; public function __construct(int $x) { if ($this->p === null) { echo 1; } } }
                class LiteralName { public int $p; public function __construct() { $this->{"p"} = 1; } }
                class Fails {
                    public int $p;
                    public function __construct(int $x) { if ($x) { $this->p = 1; } else { $this->fail(); } }
                    private function fail(): void { throw new Exception(); }
                }',
            ['InTernary::$p', 'NullCheckWithout::$p', 'Unset_::$p'],
        ];
    }

    /**
     * @param list<string> $issues
     */
    #[DataProvider('providerIssuesOfTheBodies')]
    public function testIssuesOfTheBodiesThatOnlyTheCompletePassKnows(string $code, array $issues): void
    {
        $file_path = self::$src_dir_path . 'somefile.php';
        $this->addFile($file_path, $code);
        $this->analyzeFile($file_path, new Context());

        $reported = [];

        foreach (IssueBuffer::getIssuesDataForFile($file_path) as $issue) {
            $reported[] = $issue->type . ':' . $issue->line_from;
        }

        self::assertSame($issues, array_values(array_intersect($issues, $reported)));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function providerIssuesOfTheBodies(): iterable
    {
        yield 'untypedPropertyReadByAFollowedMethod' => [
            '<?php
                class A {
                    public $untyped;
                    public int $p;
                    public function __construct() { $this->untyped = $_GET["a"]; $this->show(); }
                    private function show(): void { echo (string) $this->untyped; }
                }',
            ['PropertyNotSetInConstructor:4', 'MissingPropertyType:3'],
        ];
        yield 'propertyReadAfterAParentWroteAMixedValue' => [
            '<?php
                class A {
                    /** @var array<string, string> */
                    protected array $definition;
                    protected int $p;
                    /** @param mixed $definition */
                    public function __construct($definition) { $this->definition = $definition; }
                }
                class B extends A {
                    protected string $q;
                    /** @param mixed $definition */
                    public function __construct($definition) {
                        parent::__construct($definition);
                        $this->q = $this->definition["a"];
                    }
                }',
            ['PropertyNotSetInConstructor:5', 'PropertyNotSetInConstructor:9'],
        ];
        yield 'uninitializedPropertyReadInTheConstructorOfAParent' => [
            '<?php
                class A {
                    protected string $p;
                    public function __construct() { echo $this->p; }
                }
                class B extends A {}',
            ['PropertyNotSetInConstructor:3', 'UninitializedProperty:4', 'PropertyNotSetInConstructor:6'],
        ];
    }
}

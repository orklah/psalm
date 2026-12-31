<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\Parser;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use PhpParser\Comment;
use PhpParser\Error;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\ParserFactory as PhpParserFactory;
use PhpParser\PhpVersion;
use Psalm\Internal\Parser\ParserFactory;
use Psalm\Internal\PhpVisitor\PartialApplicationVisitor;
use Psalm\Internal\PhpVisitor\SimpleNameResolver;

use function array_map;
use function get_object_vars;
use function implode;
use function is_array;
use function is_object;
use function ksort;
use function strlen;
use function substr;

/**
 * The parsers of Psalm make the nodes and find the errors of those of nikic/php-parser
 */
final class ParserTest extends TestCase
{
    #[DataProvider('codes')]
    #[Test]
    public function sameNodesAndErrorsAsPhpParser(string $code): void
    {
        foreach (['7.4', '8.1', '8.5'] as $version) {
            $this->assertSame(
                self::parseWithPhpParser($code, $version),
                self::parseWithPsalm($code, $version),
                "In PHP $version",
            );
        }
    }

    #[DataProvider('codes')]
    #[Test]
    public function sameNodesAndErrorsOfTruncatedCode(string $code): void
    {
        $step = 1 + (int) (strlen($code) / 40);

        for ($length = strlen($code) - 1; $length > 0; $length -= $step) {
            $truncated = substr($code, 0, $length);
            $this->assertSame(
                self::parseWithPhpParser($truncated, '8.5'),
                self::parseWithPsalm($truncated, '8.5'),
                $truncated,
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function codes(): iterable
    {
        yield 'empty' => [''];
        yield 'only HTML' => ["<p>\n</p>"];
        yield 'HTML around code' => ["#!/usr/bin/php\n<p><?= \$a, \$b ?>\n</p><?php if (\$a): ?>x<?php else: ?>y<?php endif;"];
        yield 'comments' => [
            <<<'PHP'
                <?php
                // first
                /** @var int $a */
                # third
                $a = /* inside */ 1; // after
                function f(/** first */ int $a, /* second */ $b /* last */) {
                    // only a comment
                }
                if ($a) {
                    /** @psalm-suppress All */
                }
                /** the last one */
                PHP,
        ];
        yield 'names' => [
            <<<'PHP'
                <?php
                namespace Foo\Bar;
                use A\B, A\C as D;
                use function A\f as g, A\h;
                use const A\{X, Y as Z};
                use A\{function k, const K, L\M};
                #[B(1), \B, namespace\B]
                class E extends B implements D, \Countable, namespace\F {
                    use D, M { D::a as protected b; M::a insteadof D; }
                    const array K = [B::class, Z, X, self::K, true, NULL, \PHP_EOL];
                    public function m(?B $b, D|int $d, self $s, iterable $i): static|parent {
                        try { return new B(g(), h(), k(), strlen(''), namespace\f()); }
                        catch (B | \Exception $e) { return $e instanceof D; }
                    }
                }
                enum Suit: string implements B { case A = 'a'; }
                interface I extends B, D {}
                trait T {}
                const Q = Z;
                function f(B&D $x): void { static fn(B $y): D => $y; }
                PHP,
        ];
        yield 'names imported twice' => ["<?php\nuse A\\B; use C\\B; use function a\\f; use function b\\F; new B; f();"];
        yield 'several namespaces' => [
            "<?php\nnamespace A { use X\\B; new B; f(); }\nnamespace { new B; f(); }\nnamespace C { new B; const B = B; }",
        ];
        yield 'strings and numbers' => [
            <<<'PHP'
                <?php
                $a = ["a\n\x41\u{41}{$b['c']}$d[0]$d[-1]$d[e]$f->g ${h} {$i->j()}", 'a\'b\n', b"c", `ls $a`];
                $b = [0x1F, 0b11, 0o17, 017, 1_000, 9223372036854775808, 1.5e3, .5];
                $c = <<<A
                    text $a
                      {$b[1]}
                    A;
                $d = <<<'B'
                  raw $a
                  B;
                $e = <<<C
                C;
                PHP,
        ];
        yield 'expressions' => [
            <<<'PHP'
                <?php
                $a = $b ? $c ?: $d : $e ?? $f;
                [$a, 'k' => [$b, , $c], ...$d] = $e; list(, $x) = $y; [$a, &$b] = $c;
                $a &= $b & $c; f(&$a); $a <=> $b; $a |> f(...) |> $o->m(...) |> A::m(...);
                $o?->a->b?->c()['d']::$e::F::{$g}(); $$a->{'b' . $c}; new class(1) extends B { public $p; };
                new ($a . 'b')(...$args, name: 1); clone $a; clone($a, ['b' => 1]); print $a; exit; die(1); eval('');
                (int) $a; (float) $a; (object) $a; @f(); !$a; ~$a; -$a; +$a; ++$a; $a--; isset($a, $b['c']); empty($a);
                match (true) { $a, $b => 1, default => throw new E() };
                fn&(int ...$x) => yield $x => 1; static function () use ($a, &$b): ?int { yield from $a; yield; };
                $a and $b or $c xor $d; $a **= 2 ** 3 ** 4; include_once 'a'; $a = &$b; f(?, 1, ...);
                PHP,
        ];
        yield 'statements' => [
            <<<'PHP'
                <?php
                declare(strict_types=1);
                declare(ticks=1) { f(); }
                if ($a) f(); elseif ($b) { } else if ($c) g(); else { { h(); } }
                while ($a): break 2; endwhile; do { continue; } while ($a);
                for ($i = 0, $j = 1; $i < 1; $i++, $j--) { } for (;;); foreach ($a as $k => &$v): endforeach;
                foreach ($a as [$b, 'c' => $d]) { } switch ($a) { case 1: case 2; f(); default: } switch ($a): endswitch;
                try { } catch (E) { } finally { } goto end; end: ; static $s = 1, $t; global $g, $$h; unset($a, $b[1]);
                echo 1, 2; return $a; const A = 1, B = 2;
                PHP,
        ];
        yield 'classes' => [
            <<<'PHP'
                <?php
                /** Doc */
                #[A] final readonly class C {
                    var $a = 1, $b; protected static ?int $c = null; private(set) string $d;
                    public string $e { get => $this->e; set(string $v) { $this->e = $v; } }
                    abstract protected string $f { &get; }
                    final public const A = 1, B = 2;
                    public function __construct(private readonly int $x = 1, protected(set) ?A $y, #[B] public $z) {}
                    abstract static function &m(callable $c, array|false $d = []): never;
                    function list() { return $this->class::for; }
                }
                PHP,
        ];
        yield 'invalid modifiers and syntax' => [
            <<<'PHP'
                <?php
                class self { public public $a; abstract final function f(); final private const A = 1; static $b { get; } }
                interface I extends static { } class A { function __clone(): int {} } $this[] = [, 1]; [] = $a;
                function f(int ...$a = 1, $a) { $x-> ; $y = ; foo( ; } break $a; use A; namespace B; unset($this);
                try { } f(...$a, $b); f(a: 1, 2); new A(...); 09; "${a[}"; continue 0; $a = & new B;
                PHP,
        ];
        yield 'bad characters' => ["<?php \$a = 1\x01; \x7f \$b = '\x01'; // \x02\n\$c;"];
        yield 'end of the code' => ["<?php\nfunction f() {}\n__halt_compiler();anything <?php \$a"];
        yield 'keywords as names' => [
            '<?php class A { const class = 1, NEW = 2; function match() { A::NEW; $a->match; A::fn(); } } enum(1); '
                . 'readonly(2); function enum() {} class B { public readonly int $enum; } match($a) {}; enum Enum {}',
        ];
        yield 'deep nesting' => ['<?php $a = ' . implode('', array_map(static fn(): string => '[1, ', [1, 2, 3, 4, 5, 6, 7]))
            . ']]]]]]] . (((((1)))));'];
    }

    /** @return array{mixed, mixed} */
    private static function parseWithPhpParser(string $code, string $version): array
    {
        $errors = new Collecting();
        $statements = (new PhpParserFactory())->createForVersion(PhpVersion::fromString($version))
            ->parse($code, $errors) ?? [];
        $statements = (new NodeTraverser(new SimpleNameResolver($errors), new PartialApplicationVisitor()))
            ->traverse($statements);

        return [self::describe($statements), self::describe($errors->getErrors())];
    }

    /** @return array{mixed, mixed} */
    private static function parseWithPsalm(string $code, string $version): array
    {
        $errors = new Collecting();
        $statements = ParserFactory::create(PhpVersion::fromString($version))->parse($code, $errors) ?? [];
        $statements = (new SimpleNameResolver($errors))->resolve($statements);

        return [self::describe($statements), self::describe($errors->getErrors())];
    }

    private static function describe(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::describe(...), $value);
        }

        if ($value instanceof Node) {
            $attributes = $value->getAttributes();
            ksort($attributes);
            $described = ['class' => $value::class, 'attributes' => self::describe($attributes)];

            foreach ($value->getSubNodeNames() as $name) {
                $described[$name] = self::describe($value->$name);
            }

            return $described;
        }

        if ($value instanceof Comment) {
            return [$value::class, $value->jsonSerialize()];
        }

        if ($value instanceof Error) {
            return [$value->getRawMessage(), $value->getAttributes()];
        }

        return is_object($value) ? [$value::class, get_object_vars($value)] : $value;
    }
}

<?php

declare(strict_types=1);

// Réécritures qui gardent le sens du code. Dans le doute, un endroit n'est pas réécrit.

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

/** Ce que les réécritures ont besoin de savoir du fichier entier */
final class FileInfo
{
    /** @var array<string, list<Node\FunctionLike>> */
    public array $functions = [];
    /** @var array<string, list<Stmt\ClassMethod>> */
    public array $methods = [];
    /** @var array<string, Stmt\ClassLike> */
    public array $classes = [];
    public bool $no_named = false;
    public bool $reads_scope = false;
    public bool $destructors = false;
    public bool $declares_repeated_class = false;

    /**
     * @param array<Stmt> $ast
     * @param array<int, array{int, string}> $references position => Classe::methode()
     * @param array<int, array{int, string}> $types position => type
     */
    public function __construct(array $ast, string $code, public array $references, public array $types, public string $php)
    {
        foreach ((new NodeFinder)->find($ast, static fn(Node $n): bool => $n instanceof Stmt\Function_ || $n instanceof Stmt\ClassLike) as $n) {
            if ($n instanceof Stmt\Function_) {
                $this->functions[strtolower((string) $n->namespacedName)][] = $n;
            } elseif ($n instanceof Stmt\ClassLike) {
                if ($n->namespacedName !== null) {
                    $k = strtolower((string) $n->namespacedName);
                    $this->declares_repeated_class = $this->declares_repeated_class || isset($this->classes[$k]);
                    $this->classes[$k] = $n;
                }
                foreach ($n->getMethods() as $m) {
                    $this->methods[$m->name->toLowerString()][] = $m;
                }
            }
        }
        // __call() reçoit les noms comme clés : le sens change
        $this->no_named = preg_match('/no-named-arguments|__call/i', $code) === 1;
        $this->reads_scope = preg_match('/\b(compact|extract|get_defined_vars|func_get_args?|func_num_args|GLOBALS|parse_str|eval|include|require)\b|\$\$|\$\{/i', $code) === 1;
        $this->destructors = preg_match('/__destruct|WeakMap|WeakReference/i', $code) === 1;
    }

    /** @return list<array{string, bool, bool}>|null nom, par référence, variadique */
    public function paramsOf(Node\FunctionLike $f): ?array
    {
        if ((new NodeFinder)->findFirst($f->getStmts() ?? [], static fn(Node $n): bool => $n instanceof Expr\FuncCall
            && $n->name instanceof Node\Name && str_starts_with($n->name->toLowerString(), 'func_'))) {
            return null;
        }
        return array_map(static fn(Node\Param $p): array => [(string) $p->var->name, $p->byRef, $p->variadic], $f->getParams());
    }

    public static function hasAssertion(Node $n): bool
    {
        return stripos((string) $n->getDocComment()?->getText(), 'assert') !== false;
    }

    /** @return array{list<array{string, bool, bool}>, bool, string}|null paramètres, porte des assertions, nom */
    public function callee(Node $call): ?array
    {
        if ($call instanceof Expr\FuncCall) {
            if (!$call->name instanceof Node\Name) {
                return null;
            }
            $native = self::nativeName($call->name, $this);
            if ($native !== null) {
                $p = self::reflected(new ReflectionFunction($native));
                return $p === null ? null : [$p, $native === 'assert' || str_starts_with($native, 'is_'), $native];
            }
            $names = [strtolower((string) ($call->name->getAttribute('namespacedName') ?? $call->name->getAttribute('resolvedName') ?? $call->name))];
            $names[] = $call->name->toLowerString();
            foreach ($names as $name) {
                if (isset($this->functions[$name])) {
                    if (count($this->functions[$name]) > 1) {
                        return null;
                    }
                    $f = $this->functions[$name][0];
                    $p = $this->paramsOf($f);
                    return $p === null ? null : [$p, self::hasAssertion($f), 'fonction du cas'];
                }
            }
            return null;
        }
        if ($call instanceof Expr\New_) {
            if (!$call->class instanceof Node\Name || $call->class->isSpecialClassName() || $this->declares_repeated_class) {
                return null;
            }
            $class = strtolower((string) ($call->class->getAttribute('resolvedName') ?? $call->class));
            for ($i = 0; $i < 20 && isset($this->classes[$class]); $i++) {
                $c = $this->classes[$class];
                $m = $c->getMethod('__construct');
                if ($m) {
                    $p = $this->paramsOf($m);
                    return $p === null ? null : [$p, self::hasAssertion($m), 'constructeur du cas'];
                }
                if (!$c instanceof Stmt\Class_ || $c->getTraitUses() || !$c->extends) {
                    return null;
                }
                $class = strtolower((string) ($c->extends->getAttribute('resolvedName') ?? $c->extends));
            }
            if (class_exists($class, false) && ($r = new ReflectionClass($class))->isInternal() && ($ctor = $r->getConstructor())) {
                $p = self::reflected($ctor);
                return $p === null ? null : [$p, false, 'new ' . $r->getName()];
            }
            return null;
        }
        if (($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall || $call instanceof Expr\StaticCall)
            && $call->name instanceof Node\Identifier
        ) {
            $name = $call->name->toLowerString();
            // le constructeur d'un parent natif n'est pas dans le cas
            if ($name === '__construct' && (!$call instanceof Expr\StaticCall || !$call->class instanceof Node\Name || $call->class->toLowerString() === 'parent')) {
                return null;
            }
            // le type du receveur, tel que Psalm l'a trouvé, ou la classe écrite
            if ($call instanceof Expr\StaticCall) {
                if (!$call->class instanceof Node\Name) {
                    return null;
                }
                $class = $call->class->isSpecialClassName() ? null
                    : strtolower((string) ($call->class->getAttribute('resolvedName') ?? $call->class));
            } elseif ($call->var instanceof Expr\Variable && $call->var->name === 'this') {
                $class = null;
            } else {
                $ref = $this->references[$call->name->getStartFilePos()][1] ?? null;
                if ($ref === null || !str_contains($ref, '::')) {
                    return null;
                }
                $class = strtolower(ltrim(explode('::', $ref)[0], '\\'));
            }
            if ($class !== null && !isset($this->classes[$class])) {
                if (!isset($this->methods[$name]) && class_exists($class, false) && ($r = new ReflectionClass($class))->isInternal()
                    && $r->hasMethod($name)
                ) {
                    $p = self::reflected($r->getMethod($name));
                    return $p === null ? null : [$p, false, $r->getName() . '::' . $r->getMethod($name)->getName()];
                }
                return null;
            }
            // toutes les déclarations de ce nom dans le cas ont les mêmes paramètres : peu importe laquelle est appelée
            if (!isset($this->methods[$name])) {
                return null;
            }
            $found = null;
            $assert = false;
            foreach ($this->methods[$name] as $m) {
                $p = $this->paramsOf($m);
                if ($p === null || ($found !== null && $found !== $p)) {
                    return null;
                }
                $found = $p;
                $assert = $assert || self::hasAssertion($m);
            }
            return [$found, $assert, 'méthode du cas'];
        }
        return null;
    }

    public static function nativeName(Node\Name $name, self $info): ?string
    {
        $candidates = $name->hasAttribute('resolvedName')
            ? [(string) $name->getAttribute('resolvedName')]
            : [(string) $name->getAttribute('namespacedName'), (string) $name];
        foreach ($candidates as $c) {
            $c = ltrim($c, '\\');
            if ($c === '') {
                continue;
            }
            if (isset($info->functions[strtolower($c)])) {
                return null;
            }
            if (!str_contains($c, '\\') && function_exists($c) && !in_array(strtolower($c), ['clone', 'exit', 'die'], true)) {
                $r = new ReflectionFunction($c);
                return $r->isInternal() ? $r->getName() : null;
            }
        }
        return null;
    }

    /** @return list<array{string, bool, bool}>|null */
    private static function reflected(ReflectionFunctionAbstract $f): ?array
    {
        $r = [];
        foreach ($f->getParameters() as $p) {
            $r[] = [$p->getName(), $p->isPassedByReference(), $p->isVariadic()];
        }
        return $r;
    }
}

/** Parcourt les endroits à réécrire dans un ordre fixe, et réécrit ceux de $only (tous si null) */
abstract class Rewriter extends NodeVisitorAbstract
{
    /** @var list<string> ce qu'est chaque endroit */
    public array $sites = [];

    /** @param array<int, true>|null $only */
    public function __construct(protected FileInfo $info, private ?array $only)
    {
    }

    protected function take(string $label): bool
    {
        $i = count($this->sites);
        $this->sites[] = $label;
        return $this->only === null || isset($this->only[$i]);
    }

    protected static function isCall(?Node $e): bool
    {
        return ($e instanceof Expr\FuncCall || $e instanceof Expr\StaticCall || $e instanceof Expr\MethodCall
            || $e instanceof Expr\NullsafeMethodCall || $e instanceof Expr\New_) && !($e instanceof Expr\CallLike && $e->isFirstClassCallable());
    }

    protected static function shape(Node $e): string
    {
        $s = $e->getType();
        if ($e instanceof Expr\FuncCall && $e->name instanceof Node\Name) {
            return $s . ' ' . $e->name->toLowerString();
        }
        if ($e instanceof Expr\BooleanNot) {
            return '!' . self::shape($e->expr);
        }
        return $s;
    }

    /** @param class-string<Node> $class */
    protected static function contains(Node|array $n, string ...$class): bool
    {
        return (new NodeFinder)->findFirst($n, static function (Node $x) use ($class): bool {
            foreach ($class as $c) {
                if ($x instanceof $c) {
                    return true;
                }
            }
            return false;
        }) !== null;
    }
}

/** 1. if (C) {A} else {B} => if (!(C)) {B} else {A} */
final class NegateIf extends Rewriter
{
    public function leaveNode(Node $node)
    {
        if (!$node instanceof Stmt\If_ || $node->else === null || $node->elseifs
            || self::contains([...$node->stmts, ...$node->else->stmts], Stmt\Function_::class, Stmt\Label::class)
            || (new NodeFinder)->findFirst([...$node->stmts, ...$node->else->stmts], static fn(Node $n): bool => $n instanceof Stmt\ClassLike && $n->name !== null)
        ) {
            return null;
        }
        if (!$this->take(self::shape($node->cond))) {
            return null;
        }
        [$node->stmts, $node->else->stmts] = [$node->else->stmts, $node->stmts];
        $node->cond = new Expr\BooleanNot($node->cond);
        return $node;
    }
}

/** 2. arguments nommés */
final class NameArgs extends Rewriter
{
    public function leaveNode(Node $node)
    {
        if (!self::isCall($node) || $this->info->no_named || !$node->args) {
            return null;
        }
        foreach ($node->args as $a) {
            if (!$a instanceof Node\Arg || $a->unpack || $a->name !== null) {
                return null;
            }
        }
        $callee = $this->info->callee($node);
        if ($callee === null || count($node->args) > count($callee[0])) {
            return null;
        }
        foreach ($callee[0] as [$name, , $variadic]) {
            if ($variadic || $name === '') {
                return null;
            }
        }
        if (!$this->take($callee[2])) {
            return null;
        }
        foreach ($node->args as $i => $a) {
            $a->name = new Node\Identifier($callee[0][$i][0]);
        }
        return $node;
    }
}

/** 3. use function x as zz_x */
final class AliasFunction extends Rewriter
{
    /** @var list<array<string, string>> */
    private array $stack = [[]];

    public function enterNode(Node $node)
    {
        if ($node instanceof Stmt\Namespace_) {
            $this->stack[] = [];
        }
        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($node instanceof Stmt\Namespace_) {
            $node->stmts = self::addUses($node->stmts, array_pop($this->stack));
            return $node;
        }
        if (!$node instanceof Expr\FuncCall || !$node->name instanceof Node\Name) {
            return null;
        }
        $native = FileInfo::nativeName($node->name, $this->info);
        // un nom écrit dans une autre casse a sa propre issue ; un alias déjà importé n'est pas le nom de la fonction
        if ($native === null || $node->name->getLast() !== $native || !$this->take($native)) {
            return null;
        }
        $this->stack[count($this->stack) - 1][$native] = 'zz_' . $native;
        $node->name = new Node\Name('zz_' . $native, $node->name->getAttributes());
        return $node;
    }

    public function afterTraverse(array $nodes)
    {
        return self::addUses($nodes, $this->stack[0]);
    }

    /** @param array<string, string> $uses */
    private static function addUses(array $stmts, array $uses): array
    {
        $new = [];
        foreach ($uses as $native => $alias) {
            $new[] = new Stmt\Use_([new Node\UseItem(new Node\Name($native), new Node\Identifier($alias))], Stmt\Use_::TYPE_FUNCTION);
        }
        $at = 0;
        while (isset($stmts[$at]) && $stmts[$at] instanceof Stmt\Declare_) {
            $at++;
        }
        array_splice($stmts, $at, 0, $new);
        return $stmts;
    }
}

/** 4. $zz_tmp = E; f($zz_tmp); */
final class UseTemporary extends Rewriter
{
    /** @var list<bool> */
    private array $by_ref = [];

    public function enterNode(Node $node)
    {
        if ($node instanceof Node\FunctionLike) {
            $this->by_ref[] = $node->returnsByRef();
        }
        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($node instanceof Node\FunctionLike) {
            array_pop($this->by_ref);
            return null;
        }
        if ($this->info->reads_scope || $this->info->destructors || $node->getDocComment() !== null) {
            return null;
        }
        if ($node instanceof Stmt\Return_ && $node->expr !== null) {
            if (end($this->by_ref) === true || !self::movable($node->expr) || !$this->take('return ' . self::shape($node->expr))) {
                return null;
            }
            [$assign, $node->expr] = $this->temporary($node->expr);
            return $this->pair($assign, $node);
        }
        if (!$node instanceof Stmt\Expression) {
            return null;
        }
        $call = $node->expr;
        if ($call instanceof Expr\Assign && $call->var instanceof Expr\Variable && is_string($call->var->name)) {
            $call = $call->expr;
        }
        if (!self::isCall($call) || !isset($call->args[0]) || !$call->args[0] instanceof Node\Arg || $call->args[0]->unpack
            || ($call instanceof Expr\MethodCall && !($call->var instanceof Expr\Variable && $call->var->name === 'this'))
            || $call instanceof Expr\NullsafeMethodCall
            || !self::movable($call->args[0]->value)
        ) {
            return null;
        }
        $callee = $this->info->callee($call);
        if ($callee === null || $callee[1] || $call->args[0]->name !== null) {
            return null;
        }
        $param = $callee[0][0] ?? null;
        if ($param === null || $param[1] || !$this->take($callee[2] . '(' . self::shape($call->args[0]->value) . ')')) {
            return null;
        }
        [$assign, $call->args[0]->value] = $this->temporary($call->args[0]->value);
        return $this->pair($assign, $node);
    }

    private static function movable(Expr $e): bool
    {
        // une variable ou une fermeture perdraient ce que Psalm apprend à leur sujet au passage
        return !$e instanceof Expr\Variable && !$e instanceof Expr\Closure && !$e instanceof Expr\ArrowFunction
            && !($e instanceof Expr\Array_ && self::contains($e, Expr\Closure::class, Expr\ArrowFunction::class))
            && !self::contains($e, Expr\Yield_::class, Expr\YieldFrom::class)
            && !($e instanceof Expr\New_ && $e->class instanceof Stmt\Class_)
            && !$e instanceof Expr\Throw_ && !$e instanceof Expr\Exit_;
    }

    /** @return array{Stmt\Expression, Expr\Variable} */
    private function temporary(Expr $e): array
    {
        $name = 'zz_tmp' . count($this->sites);
        return [new Stmt\Expression(new Expr\Assign(new Expr\Variable($name), $e)), new Expr\Variable($name)];
    }

    private function pair(Stmt $assign, Stmt $node): array
    {
        $assign->setAttribute('comments', $node->getComments());
        $node->setAttribute('comments', []);
        return [$assign, $node];
    }
}

/** 5. switch => match */
final class SwitchToMatch extends Rewriter
{
    public function leaveNode(Node $node)
    {
        if (!$node instanceof Stmt\Switch_ || $node->getDocComment() !== null || !$node->cases) {
            return null;
        }
        $kind = $this->subjectKind($node->cond);
        if ($kind === null) {
            return null;
        }
        $arms = [];
        $conds = [];
        $default = null;
        $is_default = false;
        $var = null;
        $returns = null;
        $last = count($node->cases) - 1;
        foreach ($node->cases as $i => $case) {
            if ($case->getDocComment() !== null) {
                return null;
            }
            if ($case->cond === null) {
                $is_default = true;
            } elseif (!$this->comparable($kind, $case->cond)) {
                return null;
            } else {
                $conds[] = $case->cond;
            }
            if (!$case->stmts) {
                if ($i === $last) {
                    return null;
                }
                continue;
            }
            $body = $case->stmts;
            foreach ($body as $s) {
                if ($s->getDocComment() !== null) {
                    return null;
                }
            }
            if (count($body) === 1 && $body[0] instanceof Stmt\Return_ && $body[0]->expr !== null) {
                if ($returns === false) {
                    return null;
                }
                $returns = true;
                $value = $body[0]->expr;
            } elseif ($body[0] instanceof Stmt\Expression && $body[0]->expr instanceof Expr\Throw_ && count($body) === 1) {
                $value = $body[0]->expr;
            } elseif ($body[0] instanceof Stmt\Expression && $body[0]->expr instanceof Expr\Assign
                && $body[0]->expr->var instanceof Expr\Variable && is_string($body[0]->expr->var->name)
                && (count($body) === 2 && $body[1] instanceof Stmt\Break_ && $body[1]->num === null || count($body) === 1 && $i === $last)
            ) {
                if ($returns === true || ($var !== null && $var !== $body[0]->expr->var->name)) {
                    return null;
                }
                $returns = false;
                $var = $body[0]->expr->var->name;
                $value = $body[0]->expr->expr;
            } else {
                return null;
            }
            if ($is_default) {
                if ($default !== null) {
                    return null;
                }
                $default = $value;
            } else {
                $arms[] = new Node\MatchArm($conds, $value);
            }
            $conds = [];
            $is_default = false;
        }
        if ($default === null || $returns === null || !$arms) {
            return null;
        }
        $arms[] = new Node\MatchArm(null, $default);
        if (!$this->take($kind . ($returns ? ' return' : ' affectation'))) {
            return null;
        }
        $match = new Expr\Match_($node->cond, $arms);
        $new = $returns ? new Stmt\Return_($match) : new Stmt\Expression(new Expr\Assign(new Expr\Variable($var), $match));
        $new->setAttribute('comments', $node->getComments());
        return $new;
    }

    private function subjectKind(Expr $e): ?string
    {
        if ($e instanceof Expr\ConstFetch && $e->name->toLowerString() === 'true') {
            return 'true';
        }
        if ($e instanceof Expr\FuncCall && $e->name instanceof Node\Name
            && in_array(FileInfo::nativeName($e->name, $this->info), ['gettype', 'get_debug_type', 'strtolower', 'get_class'], true)
        ) {
            return 'string';
        }
        if ($e instanceof Expr\ClassConstFetch && $e->name instanceof Node\Identifier && $e->name->toLowerString() === 'class') {
            return 'string';
        }
        $type = $this->info->types[$e->getStartFilePos()] ?? null;
        if ($e instanceof Expr\PropertyFetch && $e->name instanceof Node\Identifier) {
            $type = $this->info->types[$e->name->getStartFilePos()] ?? null;
        } elseif (!$e instanceof Expr\Variable) {
            return null;
        }
        if ($type === null) {
            return null;
        }
        $kinds = [];
        $null = false;
        // un littéral contenant | donne des morceaux inconnus : pas de réécriture
        foreach (explode('|', $type[1]) as $t) {
            if ($t === 'null') {
                $null = true;
            } elseif (preg_match('/^(int|int<[^>]*>|int\(-?\d+\)|-?\d+|positive-int)$/', $t)) {
                $kinds['int'] = true;
            } elseif (preg_match("/^((non-(empty|falsy)-)?(lowercase-|literal-)?string|class-string(<[^>]*>)?|string\\(.*\\)|'[^']*')$/", $t)) {
                $kinds['string'] = true;
            } elseif (preg_match('/^(?:enum\()?([\w\\\\]+)(?:::\w+\)?)?$/', $t, $m) && ($this->info->classes[strtolower($m[1])] ?? null) instanceof Stmt\Enum_) {
                $kinds['enum'] = true;
            } else {
                return null;
            }
        }
        return count($kinds) === 1 ? ($null ? '?' : '') . array_key_first($kinds) : null;
    }

    private function comparable(string $kind, Expr $c): bool
    {
        if ($kind === 'true') {
            return $c instanceof Expr\Instanceof_ || $c instanceof Expr\BooleanNot || $c instanceof Expr\Isset_ || $c instanceof Expr\Empty_
                || $c instanceof Expr\BinaryOp\Identical || $c instanceof Expr\BinaryOp\NotIdentical || $c instanceof Expr\BinaryOp\Equal
                || $c instanceof Expr\BinaryOp\NotEqual || $c instanceof Expr\BinaryOp\Smaller || $c instanceof Expr\BinaryOp\SmallerOrEqual
                || $c instanceof Expr\BinaryOp\Greater || $c instanceof Expr\BinaryOp\GreaterOrEqual || $c instanceof Expr\BinaryOp\BooleanAnd
                || $c instanceof Expr\BinaryOp\BooleanOr
                || ($c instanceof Expr\FuncCall && $c->name instanceof Node\Name && str_starts_with((string) FileInfo::nativeName($c->name, $this->info), 'is_'));
        }
        $null = $kind[0] === '?';
        return match (ltrim($kind, '?')) {
            'int' => $c instanceof Scalar\Int_ && (!$null || $c->value !== 0),
            'string' => ($c instanceof Scalar\String_ && !is_numeric($c->value) && (!$null || $c->value !== ''))
                || ($c instanceof Expr\ClassConstFetch && $c->name instanceof Node\Identifier && $c->name->toLowerString() === 'class'
                    && $c->class instanceof Node\Name),
            'enum' => $c instanceof Expr\ClassConstFetch && $c->class instanceof Node\Name && $c->name instanceof Node\Identifier
                && (($enum = $this->info->classes[strtolower((string) ($c->class->getAttribute('resolvedName') ?? $c->class))] ?? null) instanceof Stmt\Enum_)
                && self::isEnumCase($enum, (string) $c->name),
            default => false,
        };
    }

    private static function isEnumCase(Stmt\Enum_ $enum, string $name): bool
    {
        foreach ($enum->stmts as $s) {
            if ($s instanceof Stmt\EnumCase && (string) $s->name === $name) {
                return true;
            }
        }
        return false;
    }
}

const REWRITES = ['neg' => NegateIf::class, 'named' => NameArgs::class, 'alias' => AliasFunction::class, 'tmp' => UseTemporary::class, 'match' => SwitchToMatch::class];

/** @return array<Stmt> */
function parseCode(string $code): array
{
    $ast = (new ParserFactory)->createForNewestSupportedVersion()->parse($code) ?? [];
    $t = new NodeTraverser(new NameResolver(null, ['replaceNodes' => false]));
    return $t->traverse($ast);
}

function printCode(array $ast): string
{
    return (new Standard(['shortArraySyntax' => true]))->prettyPrintFile($ast) . "\n";
}

/**
 * @param array<int, true>|null $only
 * @return array{string, list<string>}
 */
function rewrite(string $code, string $kind, array $maps, string $php, ?array $only = null): array
{
    $ast = parseCode($code);
    $class = REWRITES[$kind];
    $v = new $class(new FileInfo($ast, $code, $maps[0] ?? [], $maps[1] ?? [], $php), $only);
    $ast = (new NodeTraverser($v))->traverse($ast);
    return [printCode($ast), $v->sites];
}

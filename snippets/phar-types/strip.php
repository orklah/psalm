<?php

// Removes parameter types from src/ of a Psalm checkout: php strip.php <checkout> narrow|wide
//
// narrow: class types only (no scalar, array, callable, iterable: PHP converts some scalars on the way in), of
//         functions, closures, private methods, and final methods or methods of final classes.
// wide:   every type, and every method of Psalm\Internal\* too.
// Promoted constructor parameters keep their type (it is the property's).

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

[, $root, $mode] = $argv;
$root = realpath($root);
require "$root/vendor/autoload.php";

$visitor = new class ($mode === 'wide') extends NodeVisitorAbstract {
    /** @var list<array{int, int}> */
    public array $cuts = [];
    /** @var list<bool> */
    private array $open = [];
    public bool $internal = false;
    public int $seen = 0;
    public int $cut_scalars = 0;

    public function __construct(private readonly bool $wide)
    {
    }

    private function onlyClasses(Node $type): bool
    {
        if ($type instanceof Node\NullableType) {
            return $this->onlyClasses($type->type);
        }
        if ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
            foreach ($type->types as $inner) {
                if (!$this->onlyClasses($inner)) {
                    return false;
                }
            }
            return true;
        }
        return $type instanceof Node\Name || ($type instanceof Node\Identifier && $type->toLowerString() === 'null');
    }

    public function enterNode(Node $node)
    {
        if ($node instanceof Node\Stmt\Namespace_) {
            $this->internal = str_starts_with((string) $node->name . '\\', 'Psalm\\Internal\\');
        }
        if ($node instanceof Node\Stmt\ClassLike) {
            $this->open[] = !($node instanceof Node\Stmt\Enum_ || $node instanceof Node\Stmt\Class_ && $node->isFinal());
        }
        if (!$node instanceof Node\FunctionLike || $node instanceof Node\PropertyHook) {
            return null;
        }
        $eligible = !$node instanceof Node\Stmt\ClassMethod
            || $node->isPrivate() || $node->isFinal() || !end($this->open)
            || ($this->wide && $this->internal);
        foreach ($node->getParams() as $param) {
            if ($param->type === null) {
                continue;
            }
            $this->seen++;
            if (!$eligible || $param->flags !== 0 || (!$this->wide && !$this->onlyClasses($param->type))) {
                continue;
            }
            $this->cuts[] = [$param->type->getStartFilePos(), $param->type->getEndFilePos() + 1];
        }
        return null;
    }

    public function leaveNode(Node $node)
    {
        if ($node instanceof Node\Stmt\ClassLike) {
            array_pop($this->open);
        }
        return null;
    }
};

$parser = (new ParserFactory())->createForHostVersion();
$cut = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src/Psalm", FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $code = file_get_contents($file->getPathname());
    $visitor->cuts = [];
    $visitor->internal = false;
    (new NodeTraverser($visitor))->traverse($parser->parse($code));
    foreach (array_reverse($visitor->cuts) as [$from, $to]) {
        // the line breaks of a type stay: traces keep the line numbers of the source
        $lines = str_repeat("\n", substr_count(substr($code, $from, $to - $from), "\n"));
        $to += strspn($code, ' ', $to);
        $code = substr($code, 0, $from) . $lines . substr($code, $to);
    }
    if ($visitor->cuts !== []) {
        $cut += count($visitor->cuts);
        file_put_contents($file->getPathname(), $code);
    }
}
echo "RESULT $mode: removed $cut of $visitor->seen parameter types\n";

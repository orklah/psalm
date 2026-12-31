<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\PhpVisitor\Reflector;

use PHPUnit\Framework\Attributes\Test;
use Psalm\Internal\Provider\FileStorageProvider;
use Psalm\Tests\TestCase;

final class TypeHintResolverTest extends TestCase
{
    /**
     * The functions with the same return type have one instance of it
     */
    #[Test]
    public function returningByReferenceIsNotSharedByTheFunctionsOfTheSameType(): void
    {
        $this->addFile(
            'somefile.php',
            '<?php
                function a(): ?array { return null; }
                function &b(): ?array { static $a = null; return $a; }
                /** @return list<int>|null */
                function &c(): ?array { static $a = null; return $a; }
                function d(): ?array { return null; }
                function &e(): array { static $a = []; return $a; }
                function f(): array { return []; }
                ',
        );
        $codebase = $this->project_analyzer->getCodebase();
        $codebase->scanner->addFileToShallowScan('somefile.php');
        $codebase->scanFiles();

        $by_ref = [];
        foreach (FileStorageProvider::getAll()['somefile.php']->functions ?? [] as $name => $function) {
            $by_ref[$name] = [
                (string) $function->signature_return_type,
                $function->return_type?->by_ref,
                $function->signature_return_type?->by_ref,
            ];
        }

        $this->assertSame([
            'a' => ['array<array-key, mixed>|null', false, false],
            'b' => ['array<array-key, mixed>|null', true, true],
            'c' => ['array<array-key, mixed>|null', true, true],
            'd' => ['array<array-key, mixed>|null', false, false],
            'e' => ['array<array-key, mixed>', true, true],
            'f' => ['array<array-key, mixed>', false, false],
        ], $by_ref);
    }
}

<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal\TypeVisitor;

use Psalm\Internal\TypeVisitor\ProjectPathGeneralizer;
use Psalm\Tests\TestCase;
use Psalm\Type;

final class ProjectPathGeneralizerTest extends TestCase
{
    public function testGeneralizesAPathWrittenWithAnySeparator(): void
    {
        $this->testConfig->base_dir = 'C:\\lib\\project';

        $type = Type::parseString(
            "list{'C:\\\\lib\\\\project\\\\src/views', 'C:/lib/project', 'C:\\\\lib', array{'C:/lib/project/a.php': 1}}",
        );

        (new ProjectPathGeneralizer($this->project_analyzer->getCodebase()))->traverse($type);

        $this->assertSame(
            "list{non-falsy-string, non-falsy-string, 'C:\\\\lib', non-empty-array<non-falsy-string, 1>}",
            $type->getId(),
        );
    }

    public function testKeepsAnItemOptional(): void
    {
        $this->testConfig->base_dir = '/lib/project';

        $type = Type::parseString("array{dir?: '/lib/project/src', name: 'src'}");

        (new ProjectPathGeneralizer($this->project_analyzer->getCodebase()))->traverse($type);

        $this->assertSame("array{dir?: non-falsy-string, name: 'src'}", $type->getId());
    }
}

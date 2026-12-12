<?php

declare(strict_types=1);

namespace Psalm\Tests\Internal;

use PHPUnit\Framework\TestCase;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\DataFlow\NodeTable;

final class NodeTableTest extends TestCase
{
    public function testANodeEncodedAfterTheStringIdsAreForgottenReusesItsStrings(): void
    {
        $table = new NodeTable();
        $row = $table->encode(DataFlowNode::getForGlobals());
        $table->forgetStringIds();

        $this->assertSame($row, $table->encode(DataFlowNode::getForGlobals()));
        $this->assertSame(['$GLOBALS'], $table->strings);
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Ai;

use PHPUnit\Framework\TestCase;
use UpturnStudio\Ai\Tools\ToolRequest;
use UpturnStudio\AiCommerce\Model\Ai\CallBudget;
use UpturnStudio\AiCommerce\Model\Ai\CatalogInspector;
use UpturnStudio\AiCommerce\Model\Ai\Tool\GetStoreContextTool;
use UpturnStudio\AiCommerce\Model\Ai\Tool\SampleAttributeValuesTool;

class ToolTest extends TestCase
{
    public function testSamplesAreAlwaysReadFromTheFeedsStore(): void
    {
        $inspector = $this->createMock(CatalogInspector::class);
        $inspector->expects($this->once())->method('getSamples')
            ->with('product', ['color', 'size'], 3)
            ->willReturn(['color' => ['filled' => 1, 'of' => 1, 'examples' => ['Black']]]);
        $tool = new SampleAttributeValuesTool($inspector, new CallBudget(), 3);

        $result = $tool->handle(new ToolRequest(
            ['entity' => 'product', 'codes' => ['color', 7, 'size'], 'store_id' => 0]
        ));

        $this->assertSame('{"color":{"filled":1,"of":1,"examples":["Black"]}}', (string) $result);
    }

    public function testToolsStopAnsweringWhenTheBudgetIsSpent(): void
    {
        $inspector = $this->createMock(CatalogInspector::class);
        $inspector->expects($this->exactly(2))->method('getStoreContext')->willReturn([]);
        $tool = new GetStoreContextTool($inspector, new CallBudget(2), 1);

        $tool->handle(new ToolRequest());
        $tool->handle(new ToolRequest());

        $this->assertStringContainsString('limit', (string) $tool->handle(new ToolRequest()));
    }
}

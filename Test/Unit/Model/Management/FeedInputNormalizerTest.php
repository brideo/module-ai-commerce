<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Management;

use PHPUnit\Framework\TestCase;
use UpturnStudio\AiCommerce\Model\Management\FeedInputNormalizer;

/**
 * @covers \UpturnStudio\AiCommerce\Model\Management\FeedInputNormalizer
 */
class FeedInputNormalizerTest extends TestCase
{
    /**
     * @var FeedInputNormalizer
     */
    private FeedInputNormalizer $normalizer;

    protected function setUp(): void
    {
        $this->normalizer = new FeedInputNormalizer();
    }

    public function testOnlySuppliedKeysComeBack(): void
    {
        $this->assertSame([], $this->normalizer->normalize([]));
        $this->assertSame(['name' => 'Shop'], $this->normalizer->normalize(['name' => '  Shop ', 'ignored' => 1]));
    }

    public function testValuesFromAnAdminFormAreTyped(): void
    {
        $out = $this->normalizer->normalize([
            'store_id' => '2',
            'is_active' => '0',
            'format' => ' CSV ',
            'price_tax' => '',
            'cron_expression' => '  ',
            'filters' => [
                'category_ids' => ['3', '3', '0', 'x'],
                'product_types' => ['simple', ' simple', ''],
                'visibility' => '4',
                'exclude_out_of_stock' => '1',
            ],
        ]);

        $this->assertSame(2, $out['store_id']);
        $this->assertFalse($out['is_active']);
        $this->assertSame('csv', $out['format']);
        $this->assertSame('auto', $out['price_tax']);
        $this->assertNull($out['cron_expression']);
        $this->assertSame([3], $out['filters']['category_ids']);
        $this->assertSame(['simple'], $out['filters']['product_types']);
        $this->assertSame([4], $out['filters']['visibility']);
        $this->assertTrue($out['filters']['exclude_out_of_stock']);
        $this->assertArrayNotHasKey('attribute_set_ids', $out['filters']);
    }

    public function testClearingAFieldIsDifferentFromLeavingItOut(): void
    {
        $out = $this->normalizer->normalize(['cron_expression' => '', 'filters' => ['category_ids' => []]]);

        $this->assertNull($out['cron_expression']);
        $this->assertSame([], $out['filters']['category_ids']);
    }

    public function testMappingRowsAreCleanedAndTheLastRowPerAttributeWins(): void
    {
        $rows = $this->normalizer->normalizeMappingRows([
            ['field' => ' title ', 'source' => 'static', 'value' => 'First', 'use_parent' => true, 'extra' => 'x'],
            ['field' => '', 'source' => ''],
            ['field' => 'brand', 'source' => 'attribute:manufacturer', 'use_parent' => '1'],
            ['field' => 'title', 'source' => 'static', 'value' => 'Second'],
            'not a row',
            ['field' => '', 'source' => 'static'],
        ]);

        $this->assertSame(['title', 'brand', ''], array_column($rows, 'field'));
        $this->assertSame('Second', $rows[0]['value']);
        $this->assertSame('0', $rows[0]['use_parent']);
        $this->assertSame('1', $rows[1]['use_parent']);
        $this->assertSame(['field', 'source', 'value', 'fallback', 'use_parent'], array_keys($rows[0]));
    }
}

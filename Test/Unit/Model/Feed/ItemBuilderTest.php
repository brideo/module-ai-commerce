<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Feed;

use Magento\Catalog\Model\Product;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\Feed\FieldFormatter;
use UpturnStudio\AiCommerce\Model\Feed\ItemBuilder;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;
use UpturnStudio\AiCommerce\Model\Feed\ValueResolver;
use UpturnStudio\AiCommerce\Model\Feed\ValueSanitizer;
use UpturnStudio\AiCommerce\Test\Unit\Fixtures\ConfiguredFieldPool;

class ItemBuilderTest extends TestCase
{
    /**
     * Rows for every required field; the test value rides along in "raw".
     */
    private const REQUIRED = [
        'item_id' => 'SKU-1',
        'title' => 'Trail shoes',
        'description' => 'Waterproof trail shoes.',
        'url' => 'https://example.test/trail.html',
        'brand' => 'Northline',
        'seller_name' => 'Northline Outdoor',
        'image_url' => 'https://example.test/media/trail.jpg',
        'availability' => 'in_stock',
        'price' => '79.99',
        'target_countries' => 'US',
        'store_country' => 'US',
    ];

    /**
     * @var ItemBuilder
     */
    private ItemBuilder $itemBuilder;

    /**
     * @var ProductContext
     */
    private ProductContext $context;

    protected function setUp(): void
    {
        $valueResolver = $this->createStub(ValueResolver::class);
        $valueResolver->method('resolve')->willReturnCallback(
            static fn (array $row): array => (array) ($row['raw'] ?? [])
        );
        $pool = ConfiguredFieldPool::create();
        $this->itemBuilder = new ItemBuilder($valueResolver, new FieldFormatter($pool, new ValueSanitizer()), $pool);

        $store = $this->createConfiguredStub(Store::class, ['getCurrentCurrencyCode' => 'USD', 'getId' => 1]);
        $this->context = new ProductContext(
            $this->createStub(Product::class),
            null,
            $store,
            $this->createStub(Feed::class),
            true
        );
    }

    public function testAnItemWithEveryRequiredFieldIsListedInFieldOrder(): void
    {
        $result = $this->build(['size' => '10', 'condition' => 'new']);

        $this->assertTrue($result->isListable());
        $this->assertSame('79.99 USD', $result->values['price']);
        $this->assertSame(['US'], $result->values['target_countries']);
        $keys = array_keys($result->values);
        $this->assertSame('item_id', $keys[0]);
        $this->assertLessThan(array_search('size', $keys, true), array_search('condition', $keys, true));
    }

    public function testAMissingRequiredFieldIsReported(): void
    {
        $result = $this->build(['brand' => '', 'image_url' => 'not a url']);

        $this->assertFalse($result->isListable());
        $this->assertSame(['brand', 'image_url'], $result->missing);
    }

    public function testASalePriceMustBeLowerAndInTheSameCurrency(): void
    {
        $this->assertSame('59.99 USD', $this->build(['sale_price' => '59.99'])->values['sale_price'] ?? null);
        $this->assertArrayNotHasKey('sale_price', $this->build(['sale_price' => '79.99'])->values);
        $this->assertArrayNotHasKey('sale_price', $this->build(['sale_price' => '10 EUR'])->values);
    }

    public function testVariantFieldsNeedAGroupThatDiffersFromTheItem(): void
    {
        $variant = $this->build(['group_id' => 'TRAIL', 'variant_dict' => ['color' => 'Black']]);
        $this->assertSame('TRAIL', $variant->values['group_id']);
        $this->assertTrue($variant->values['listing_has_variations']);
        $this->assertSame(['color' => 'Black'], $variant->values['variant_dict']);

        $notVariant = $this->build([
            'group_id' => 'SKU-1',
            'listing_has_variations' => 'true',
            'variant_dict' => ['color' => 'Black'],
        ]);
        $this->assertArrayNotHasKey('group_id', $notVariant->values);
        $this->assertArrayNotHasKey('listing_has_variations', $notVariant->values);
        $this->assertArrayNotHasKey('variant_dict', $notVariant->values);
    }

    public function testRatingsNeedReviews(): void
    {
        $this->assertArrayNotHasKey('star_rating', $this->build(['review_count' => '0', 'star_rating' => '4'])->values);
        $this->assertSame('4.00', $this->build(['review_count' => '3', 'star_rating' => '4'])->values['star_rating']);
        $this->assertArrayNotHasKey('store_star_rating', $this->build(['store_star_rating' => '4.7'])->values);
    }

    public function testAReturnWindowNeedsReturnsAccepted(): void
    {
        $withoutReturns = $this->build(['return_deadline_in_days' => '30'])->values;
        $withReturns = $this->build(['accepts_returns' => 'true', 'return_deadline_in_days' => '30'])->values;

        $this->assertArrayNotHasKey('return_deadline_in_days', $withoutReturns);
        $this->assertSame(30, $withReturns['return_deadline_in_days']);
    }

    public function testMeasurementsNeedTheirUnit(): void
    {
        $values = $this->build(['weight' => '2', 'length' => '30', 'width' => '20'])->values;

        $this->assertArrayNotHasKey('weight', $values);
        $this->assertArrayNotHasKey('length', $values);
    }

    public function testDimensionsAreBuiltFromTheSeparateFieldsWhenMapped(): void
    {
        $values = $this->build([
            'dimensions' => '',
            'length' => '30',
            'width' => '20',
            'dimensions_unit' => 'centimetres',
        ])->values;

        $this->assertSame(['length' => '30', 'width' => '20', 'unit' => 'cm'], $values['dimensions']);
        $this->assertArrayNotHasKey('length', $values);
        $this->assertArrayNotHasKey('dimensions_unit', $values);
    }

    public function testSeparateDimensionsStayWhenTheObjectIsNotMapped(): void
    {
        $values = $this->build(['length' => '30', 'width' => '20', 'dimensions_unit' => 'cm'])->values;

        $this->assertArrayNotHasKey('dimensions', $values);
        $this->assertSame('30', $values['length']);
    }

    public function testUnitsAreNotSentWithoutAMeasurement(): void
    {
        $values = $this->build(['item_weight_unit' => 'lb', 'dimensions_unit' => 'in'])->values;

        $this->assertArrayNotHasKey('item_weight_unit', $values);
        $this->assertArrayNotHasKey('dimensions_unit', $values);
        $this->assertSame('lb', $this->build(['weight' => '2', 'item_weight_unit' => 'lb'])->values['item_weight_unit']);
    }

    public function testOnlyOneShippingRepresentationIsSent(): void
    {
        $values = $this->build(['shipping_price' => '5', 'shipping' => 'US::Standard:5.00 USD'])->values;

        $this->assertSame('5.00 USD', $values['shipping_price']);
        $this->assertArrayNotHasKey('shipping', $values);
    }

    public function testUnknownFieldsAreIgnored(): void
    {
        $this->assertArrayNotHasKey('not_a_field', $this->build(['not_a_field' => 'x'])->values);
    }

    /**
     * @param array<string, string|array<string, string>> $values Field => raw value, on top of the required ones
     * @return \UpturnStudio\AiCommerce\Model\Feed\ItemResult
     */
    private function build(array $values): \UpturnStudio\AiCommerce\Model\Feed\ItemResult
    {
        $mapping = [];
        foreach (array_replace(self::REQUIRED, $values) as $field => $raw) {
            $mapping[] = ['field' => $field, 'source' => 'static', 'raw' => is_array($raw) ? $raw : [$raw]];
        }

        return $this->itemBuilder->build($this->context, $mapping);
    }
}

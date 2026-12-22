<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Feed;

use PHPUnit\Framework\TestCase;
use UpturnStudio\AiCommerce\Model\Feed\FieldType;
use UpturnStudio\AiCommerce\Test\Unit\Fixtures\ConfiguredFieldPool;

class FieldPoolTest extends TestCase
{
    /**
     * Every attribute of the OpenAI product feed file-upload schema.
     */
    private const SCHEMA_FIELDS = [
        'item_id', 'title', 'description', 'url', 'brand', 'seller_name', 'image_url', 'availability', 'price',
        'is_eligible_search', 'group_id', 'listing_has_variations', 'variant_dict', 'offer_id', 'gtin', 'mpn',
        'condition', 'product_category', 'material', 'color', 'size', 'gender', 'age_group', 'dimensions', 'length',
        'width', 'height', 'dimensions_unit', 'weight', 'item_weight_unit', 'additional_image_urls', 'sale_price',
        'seller_url', 'shipping_price', 'shipping', 'accepts_returns', 'return_deadline_in_days', 'return_policy',
        'review_count', 'star_rating', 'marketplace_seller', 'size_system', 'store_review_count',
        'store_star_rating', 'accepts_exchanges', 'is_digital', 'target_countries', 'store_country',
        'is_ads_eligible', 'ads_metadata', 'is_eligible_checkout', 'seller_privacy_policy', 'seller_tos',
    ];

    private const TYPES = [
        FieldType::STRING, FieldType::TEXT, FieldType::URL, FieldType::URL_LIST, FieldType::MONEY,
        FieldType::BOOLEAN, FieldType::INTEGER, FieldType::DECIMAL, FieldType::RATING, FieldType::ENUM,
        FieldType::GTIN, FieldType::COUNTRY, FieldType::COUNTRY_LIST, FieldType::STRING_MAP, FieldType::SHIPPING,
        FieldType::DIMENSIONS,
    ];

    public function testEverySchemaFieldIsDefinedAndNothingElse(): void
    {
        $this->assertEqualsCanonicalizing(self::SCHEMA_FIELDS, array_keys(ConfiguredFieldPool::definitions()));
    }

    public function testTheSchemaRequiredFieldsAreRequired(): void
    {
        $this->assertEqualsCanonicalizing(
            ['item_id', 'title', 'description', 'url', 'brand', 'seller_name', 'image_url', 'availability', 'price',
                'target_countries', 'store_country'],
            ConfiguredFieldPool::create()->getRequiredCodes()
        );
    }

    public function testEveryFieldHasALabelAndAKnownType(): void
    {
        foreach (ConfiguredFieldPool::definitions() as $code => $field) {
            $this->assertNotEmpty($field['label'] ?? '', $code);
            $this->assertContains($field['type'] ?? '', self::TYPES, $code);
            if (($field['type'] ?? '') === FieldType::ENUM) {
                $this->assertNotEmpty($field['options'] ?? [], $code . ' needs its allowed values');
            }
        }
    }

    public function testPerItemFieldsCannotBeTypedOnce(): void
    {
        $pool = ConfiguredFieldPool::create();
        foreach (['item_id', 'url', 'image_url', 'price', 'sale_price', 'gtin', 'group_id', 'variant_dict'] as $code) {
            $this->assertFalse($pool->allowsStatic($code), $code);
        }
        $this->assertTrue($pool->allowsStatic('condition'));
        $this->assertTrue($pool->allowsStatic('return_policy'));
    }

    public function testAiMayOnlyTypeBrandAndSellerName(): void
    {
        $pool = ConfiguredFieldPool::create();
        $aiStatic = array_values(array_filter(self::SCHEMA_FIELDS, [$pool, 'allowsAiStatic']));

        $this->assertSame(['brand', 'seller_name'], $aiStatic);
    }

    public function testTemplatesAreLimitedToTextAndUrlFields(): void
    {
        $pool = ConfiguredFieldPool::create();

        $this->assertTrue($pool->allowsTemplate('title'));
        $this->assertTrue($pool->allowsTemplate('offer_id'));
        $this->assertFalse($pool->allowsTemplate('price'));
        $this->assertFalse($pool->allowsTemplate('variant_dict'));
    }
}

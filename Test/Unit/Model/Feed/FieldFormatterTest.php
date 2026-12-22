<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Feed;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\AiCommerce\Model\Feed\FieldFormatter;
use UpturnStudio\AiCommerce\Model\Feed\ValueSanitizer;
use UpturnStudio\AiCommerce\Test\Unit\Fixtures\ConfiguredFieldPool;

class FieldFormatterTest extends TestCase
{
    /**
     * @var FieldFormatter
     */
    private FieldFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new FieldFormatter(ConfiguredFieldPool::create(), new ValueSanitizer());
    }

    /**
     * @return array<string, array{0: string, 1: array<int|string, string>, 2: mixed}>
     */
    public static function values(): array
    {
        return [
            'plain price gets the store currency' => ['price', ['79.9'], '79.90 USD'],
            'price with currency is kept' => ['price', ['18 gbp'], '18.00 GBP'],
            'thousands separators are removed' => ['price', ['1,299.5'], '1299.50 USD'],
            'yen has no minor units' => ['price', ['1200 JPY'], '1200 JPY'],
            'zero price is left out' => ['price', ['0'], null],
            'zero shipping is free shipping' => ['shipping_price', ['0'], '0.00 USD'],
            'text price is left out' => ['price', ['call us'], null],
            'title is cleaned and cut' => ['title', ['<b>Trail</b>   shoes'], 'Trail shoes'],
            'empty title is left out' => ['title', ['  '], null],
            'boolean yes' => ['accepts_returns', ['Yes'], true],
            'boolean zero' => ['is_ads_eligible', ['0'], false],
            'boolean nonsense' => ['is_ads_eligible', ['maybe'], null],
            'positive integer' => ['return_deadline_in_days', ['30'], 30],
            'zero day window is left out' => ['return_deadline_in_days', ['0'], null],
            'review count may be zero' => ['review_count', ['0'], 0],
            'decimal is trimmed' => ['weight', ['0.7500'], '0.75'],
            'negative decimal is left out' => ['length', ['-2'], null],
            'rating has two decimals' => ['star_rating', ['4.5'], '4.50'],
            'rating above five is left out' => ['star_rating', ['6'], null],
            'enum alias' => ['gender', ["Women's"], 'female'],
            'enum case' => ['condition', ['NEW'], 'new'],
            'upper-case enum' => ['size_system', ['uk'], 'UK'],
            'unit alias' => ['item_weight_unit', ['Kilograms'], 'kg'],
            'unknown enum is left out' => ['gender', ['robot'], null],
            'unrecognised availability is unknown' => ['availability', ['ask'], 'unknown'],
            'availability alias' => ['availability', ['In Stock'], 'in_stock'],
            'valid gtin keeps leading zeros' => ['gtin', ['09506000134352'], '09506000134352'],
            'gtin with dashes' => ['gtin', ['4006381-333931'], '4006381333931'],
            'gtin with a bad check digit' => ['gtin', ['09506000134353'], null],
            'gtin of the wrong length' => ['gtin', ['123456789'], null],
            'url' => ['url', ['https://example.com/p?a=1#x'], 'https://example.com/p?a=1#x'],
            'relative url is left out' => ['url', ['/p.html'], null],
            'url list from text' => [
                'additional_image_urls',
                ['https://e.com/a.jpg, nope, https://e.com/b.jpg'],
                ['https://e.com/a.jpg', 'https://e.com/b.jpg'],
            ],
            'countries from text' => ['target_countries', ['us, ca;mx'], ['US', 'CA', 'MX']],
            'countries from json' => ['target_countries', ['["us","xx1"]'], ['US']],
            'country' => ['store_country', ['gb'], 'GB'],
            'map from json' => ['ads_metadata', ['{"custom_label_0":"summer","":"x"}'], ['custom_label_0' => 'summer']],
            'map from pairs' => ['ads_metadata', ['a=1; b = 2'], ['a' => '1', 'b' => '2']],
            'map from a built-in' => ['variant_dict', ['color' => 'Black', 'size' => ''], ['color' => 'Black']],
            'shipping tuple' => ['shipping', ['US::Standard:5.00 USD'], 'US::Standard:5.00 USD'],
            'malformed shipping tuple' => ['shipping', ['US:Standard:5.00'], null],
        ];
    }

    #[DataProvider('values')]
    public function testValuesAreTypedForTheirField(string $field, array $values, mixed $expected): void
    {
        $this->assertSame($expected, $this->formatter->format($field, $values, 'USD'));
    }

    public function testGtinCheckDigit(): void
    {
        $this->assertTrue($this->formatter->isValidGtin('96385074'));
        $this->assertTrue($this->formatter->isValidGtin('036000291452'));
        $this->assertFalse($this->formatter->isValidGtin('036000291453'));
    }
}

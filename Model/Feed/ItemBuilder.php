<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * Builds one OpenAI feed item from the mapping, then applies the schema's rules between fields.
 */
class ItemBuilder
{
    private const DIMENSION_AXES = ['length', 'width', 'height'];

    /**
     * @param ValueResolver $valueResolver
     * @param FieldFormatter $formatter
     * @param FieldPool $fieldPool
     */
    public function __construct(
        private readonly ValueResolver $valueResolver,
        private readonly FieldFormatter $formatter,
        private readonly FieldPool $fieldPool
    ) {
    }

    /**
     * The item's typed values and any required fields it lacks.
     *
     * @param ProductContext $context
     * @param array<int, array<string, mixed>> $mapping
     * @return ItemResult
     */
    public function build(ProductContext $context, array $mapping): ItemResult
    {
        $currency = (string) $context->store->getCurrentCurrencyCode();
        $item = [];
        $composeDimensions = false;
        foreach ($mapping as $row) {
            $code = (string) ($row['field'] ?? '');
            if (!$this->fieldPool->has($code)) {
                continue;
            }
            if ($this->fieldPool->getType($code) === FieldType::DIMENSIONS) {
                $composeDimensions = true;
                continue;
            }
            $value = $this->formatter->format($code, $this->valueResolver->resolve($row, $context), $currency);
            if ($value !== null) {
                $item[$code] = $value;
            }
        }

        $item = $this->applyRules($item, $composeDimensions);

        return new ItemResult($this->order($item), $this->findMissing($item));
    }

    /**
     * Drop or adjust values the OpenAI schema only accepts in combination with others.
     *
     * @param array<string, mixed> $item
     * @param bool $composeDimensions
     * @return array<string, mixed>
     */
    public function applyRules(array $item, bool $composeDimensions = false): array
    {
        // A sale price must be lower than the price, in the same currency.
        if (isset($item['sale_price']) && !$this->isLowerPrice($item['sale_price'], $item['price'] ?? null)) {
            unset($item['sale_price']);
        }

        // Variant data only counts when the group differs from the item.
        $isVariant = isset($item['group_id'], $item['item_id']) && $item['group_id'] !== $item['item_id'];
        if (!$isVariant) {
            unset($item['group_id'], $item['listing_has_variations'], $item['variant_dict']);
        } elseif (!empty($item['variant_dict'])) {
            $item['listing_has_variations'] = true;
        }

        // Ratings need a positive count from the same review population.
        if (isset($item['star_rating']) && (int) ($item['review_count'] ?? 0) < 1) {
            unset($item['star_rating']);
        }
        if (isset($item['store_star_rating']) && (int) ($item['store_review_count'] ?? 0) < 1) {
            unset($item['store_star_rating']);
        }

        // A return window only applies when returns are accepted.
        if (isset($item['return_deadline_in_days']) && ($item['accepts_returns'] ?? null) !== true) {
            unset($item['return_deadline_in_days']);
        }

        // Measurements are not sent without their unit.
        if (isset($item['weight']) && !isset($item['item_weight_unit'])) {
            unset($item['weight']);
        }
        if (!isset($item['dimensions_unit'])) {
            foreach (self::DIMENSION_AXES as $axis) {
                unset($item[$axis]);
            }
        }

        if ($composeDimensions) {
            $item = $this->composeDimensions($item);
        }

        // ...and a unit is not sent without a measurement.
        if (!isset($item['weight'])) {
            unset($item['item_weight_unit']);
        }
        if (!array_intersect_key($item, array_flip(self::DIMENSION_AXES))) {
            unset($item['dimensions_unit']);
        }

        // Shipping is sent one way only; the plain price wins over a tuple.
        if (isset($item['shipping_price'])) {
            unset($item['shipping']);
        }

        return $item;
    }

    /**
     * Replace the separate dimension fields with the structured object when at least two axes are known.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function composeDimensions(array $item): array
    {
        $axes = array_intersect_key($item, array_flip(self::DIMENSION_AXES));
        if (count($axes) < 2 || !isset($item['dimensions_unit'])) {
            return $item;
        }
        $dimensions = [];
        foreach (self::DIMENSION_AXES as $axis) {
            if (isset($axes[$axis])) {
                $dimensions[$axis] = (string) $axes[$axis];
            }
        }
        $dimensions['unit'] = (string) $item['dimensions_unit'];
        foreach ([...self::DIMENSION_AXES, 'dimensions_unit'] as $field) {
            unset($item[$field]);
        }
        $item['dimensions'] = $dimensions;

        return $item;
    }

    /**
     * Whether the sale price is a lower amount in the same currency.
     *
     * @param mixed $salePrice
     * @param mixed $price
     * @return bool
     */
    private function isLowerPrice(mixed $salePrice, mixed $price): bool
    {
        if (!is_string($salePrice) || !is_string($price)) {
            return false;
        }
        [$saleAmount, $saleCurrency] = array_pad(explode(' ', $salePrice, 2), 2, '');
        [$amount, $currency] = array_pad(explode(' ', $price, 2), 2, '');

        return $saleCurrency === $currency && (float) $saleAmount > 0 && (float) $saleAmount < (float) $amount;
    }

    /**
     * Required fields the item has no value for.
     *
     * @param array<string, mixed> $item
     * @return string[]
     */
    private function findMissing(array $item): array
    {
        return array_values(array_filter(
            $this->fieldPool->getRequiredCodes(),
            static fn (string $code): bool => !isset($item[$code]) || $item[$code] === '' || $item[$code] === []
        ));
    }

    /**
     * Values in the order the fields are declared.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function order(array $item): array
    {
        return array_intersect_key(array_replace($this->fieldPool->getAll(), $item), $item);
    }
}

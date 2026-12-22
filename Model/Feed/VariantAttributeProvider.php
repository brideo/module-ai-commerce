<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use UpturnStudio\AiCommerce\Model\ResourceModel\CatalogData;

/**
 * The attributes each configurable product varies by, cached for the length of a feed run.
 */
class VariantAttributeProvider
{
    private const CACHE_LIMIT = 5000;

    /**
     * @var array<int, array<int, array{attribute_id: int, attribute_code: string}>>
     */
    private array $attributes = [];

    /**
     * @var string[]|null
     */
    private ?array $allCodes = null;

    /**
     * @param CatalogData $catalogData
     */
    public function __construct(
        private readonly CatalogData $catalogData
    ) {
    }

    /**
     * Load the variant attributes of these parents in one query.
     *
     * @param int[] $parentIds
     * @return void
     */
    public function prime(array $parentIds): void
    {
        $missing = array_values(array_diff(array_unique($parentIds), array_keys($this->attributes)));
        if (!$missing) {
            return;
        }
        if (count($this->attributes) > self::CACHE_LIMIT) {
            $this->attributes = [];
        }
        $loaded = $this->catalogData->getVariantAttributesByParentIds($missing);
        foreach ($missing as $parentId) {
            $this->attributes[$parentId] = $loaded[$parentId] ?? [];
        }
    }

    /**
     * Attribute ID and code of each option the parent varies by, in storefront order.
     *
     * @param int $parentId
     * @return array<int, array{attribute_id: int, attribute_code: string}>
     */
    public function getForParent(int $parentId): array
    {
        $this->prime([$parentId]);

        return $this->attributes[$parentId];
    }

    /**
     * Codes of every attribute any configurable product varies by, so they can be loaded with the products.
     *
     * @return string[]
     */
    public function getAllCodes(): array
    {
        return $this->allCodes ??= $this->catalogData->getAllVariantAttributeCodes();
    }

    /**
     * Forget everything, between feed runs.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->attributes = [];
        $this->allCodes = null;
    }
}

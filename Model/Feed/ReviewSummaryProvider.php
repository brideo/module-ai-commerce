<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use UpturnStudio\AiCommerce\Model\ResourceModel\CatalogData;

/**
 * Product review aggregates, loaded a batch at a time.
 *
 * Variants share their configurable parent's reviews on the storefront, so a variant without reviews of its own
 * takes its parent's aggregate, as the OpenAI schema asks.
 */
class ReviewSummaryProvider
{
    private const CACHE_LIMIT = 5000;

    /**
     * @var array<int, array<int, array{count: int, rating: int}|null>> Store ID => product ID => summary
     */
    private array $summaries = [];

    /**
     * @param CatalogData $catalogData
     */
    public function __construct(
        private readonly CatalogData $catalogData
    ) {
    }

    /**
     * Load the summaries of these products in one query.
     *
     * @param int[] $productIds
     * @param int $storeId
     * @return void
     */
    public function prime(array $productIds, int $storeId): void
    {
        $known = $this->summaries[$storeId] ?? [];
        $missing = array_values(array_diff(array_unique($productIds), array_keys($known)));
        if (!$missing) {
            return;
        }
        if (count($known) > self::CACHE_LIMIT) {
            $known = [];
        }
        $loaded = $this->catalogData->getReviewSummaries($missing, $storeId);
        foreach ($missing as $productId) {
            $known[$productId] = $loaded[$productId] ?? null;
        }
        $this->summaries[$storeId] = $known;
    }

    /**
     * Review count and 0-5 average for the item, null when it has no reviews.
     *
     * @param ProductContext $context
     * @return array{count: int, rating: float}|null
     */
    public function getForItem(ProductContext $context): ?array
    {
        $storeId = (int) $context->store->getId();
        $ids = array_filter([(int) $context->product->getId(), (int) $context->parent?->getId()]);
        $this->prime($ids, $storeId);

        foreach ($ids as $id) {
            $summary = $this->summaries[$storeId][$id] ?? null;
            if ($summary !== null && $summary['count'] > 0) {
                return ['count' => $summary['count'], 'rating' => round($summary['rating'] / 20, 2)];
            }
        }

        return null;
    }

    /**
     * Forget everything, between feed runs.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->summaries = [];
    }
}

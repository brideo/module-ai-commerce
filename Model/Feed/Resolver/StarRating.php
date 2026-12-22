<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ReviewSummaryProvider;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * Average product rating on a 0-5 scale; nothing when there are no reviews.
 */
class StarRating implements ResolverInterface
{
    /**
     * @param ReviewSummaryProvider $reviewSummaries
     */
    public function __construct(
        private readonly ReviewSummaryProvider $reviewSummaries
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Product Star Rating');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['star_rating'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $summary = $this->reviewSummaries->getForItem($context);

        return $summary === null ? [] : [number_format($summary['rating'], 2, '.', '')];
    }
}

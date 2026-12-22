<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ReviewSummaryProvider;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * Number of approved product reviews, shared with the parent for variants.
 */
class ReviewCount implements ResolverInterface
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
        return (string) __('Product Review Count');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['review_count'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $summary = $this->reviewSummaries->getForItem($context);

        return [(string) ($summary['count'] ?? 0)];
    }
}

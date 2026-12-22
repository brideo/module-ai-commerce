<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * "true" for variants of a configurable product, nothing for other items.
 */
class IsVariant implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Is a Variant (variants only)');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['listing_has_variations'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return $context->parent === null ? [] : ['true'];
    }
}

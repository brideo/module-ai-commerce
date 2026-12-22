<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The configurable parent's SKU, so all variants share one group.
 */
class GroupId implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Parent SKU (variants only)');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['group_id'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return $context->parent === null ? [] : [(string) $context->parent->getSku()];
    }
}

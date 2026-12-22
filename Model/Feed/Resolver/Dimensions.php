<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * Marks the dimensions field as built from the Length, Width, Height and Dimensions Unit rows. ItemBuilder
 * assembles the object once those rows are resolved, so this source has no value of its own.
 */
class Dimensions implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Built from Length, Width, Height and Dimensions Unit');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['dimensions'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return [];
    }
}

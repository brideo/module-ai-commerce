<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The product's weight as a number; pair it with the Item Weight Unit field.
 */
class Weight implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Product Weight');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['weight'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $weight = (float) $context->product->getData('weight');
        if ($weight <= 0) {
            return [];
        }

        return [rtrim(rtrim(number_format($weight, 4, '.', ''), '0'), '.')];
    }
}

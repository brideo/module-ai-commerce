<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Config;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The store's weight unit setting as kg or lb.
 */
class WeightUnit implements ResolverInterface
{
    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Store Weight Unit');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['item_weight_unit'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return [$this->config->getWeightUnit((int) $context->store->getId())];
    }
}

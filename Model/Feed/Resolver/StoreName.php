<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Config;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The store's name from Store Information, falling back to the store view's name.
 */
class StoreName implements ResolverInterface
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
        return (string) __('Store Name');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['seller_name', 'brand', 'marketplace_seller'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $name = $this->config->getStoreName((int) $context->store->getId());

        return $name === '' ? [(string) $context->store->getName()] : [$name];
    }
}

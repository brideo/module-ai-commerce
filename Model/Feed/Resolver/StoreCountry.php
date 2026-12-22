<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Config;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The store's country from Store Information, falling back to the default country.
 */
class StoreCountry implements ResolverInterface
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
        return (string) __('Store Country');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['store_country', 'target_countries'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $country = $this->config->getStoreCountry((int) $context->store->getId());

        return $country === '' ? [] : [$country];
    }
}

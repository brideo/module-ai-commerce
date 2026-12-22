<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use Magento\Framework\UrlInterface;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The store view's home page.
 */
class StoreUrl implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Store Home Page URL');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['seller_url'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return [(string) $context->store->getBaseUrl(UrlInterface::URL_TYPE_LINK)];
    }
}

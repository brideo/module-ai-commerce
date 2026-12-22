<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use Magento\Catalog\Model\Product;
use Magento\Framework\UrlInterface;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * The product's main image, falling back to its parent's.
 */
class Image implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Main Image URL');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['image_url'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $file = $this->getFile($context->product) ?? ($context->parent ? $this->getFile($context->parent) : null);
        if ($file === null) {
            return [];
        }

        return [$this->toUrl($context, $file)];
    }

    /**
     * Public URL of a product image file.
     *
     * @param ProductContext $context
     * @param string $file
     * @return string
     */
    public function toUrl(ProductContext $context, string $file): string
    {
        return $context->store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . 'catalog/product/' . ltrim($file, '/');
    }

    /**
     * The product's main image file, null when it has none.
     *
     * @param Product $product
     * @return string|null
     */
    public function getFile(Product $product): ?string
    {
        $file = (string) $product->getData('image');

        return $file === '' || $file === 'no_selection' ? null : $file;
    }
}

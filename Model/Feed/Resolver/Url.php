<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;
use UpturnStudio\AiCommerce\Model\Feed\VariantAttributeProvider;

/**
 * The storefront page for the item. A variant without its own page links to its parent with the variant's options
 * in the URL fragment (#attribute_id=option_id), which the configurable product page reads to preselect them.
 */
class Url implements ResolverInterface
{
    /**
     * @param VariantAttributeProvider $variantAttributes
     */
    public function __construct(
        private readonly VariantAttributeProvider $variantAttributes
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Product URL (variant preselected)');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['url'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        $pageProduct = $context->getPageProduct();
        $url = (string) $pageProduct->getProductUrl();
        if ($url === '') {
            return [];
        }
        if ($context->parent === null || $pageProduct !== $context->parent) {
            return [$url];
        }

        $selection = [];
        foreach ($this->variantAttributes->getForParent((int) $context->parent->getId()) as $attribute) {
            $optionId = $context->product->getData($attribute['attribute_code']);
            if (is_scalar($optionId) && (string) $optionId !== '') {
                $selection[$attribute['attribute_id']] = (string) $optionId;
            }
        }

        return [$selection ? strtok($url, '#') . '#' . http_build_query($selection) : $url];
    }
}

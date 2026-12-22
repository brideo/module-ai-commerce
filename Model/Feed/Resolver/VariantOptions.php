<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use UpturnStudio\AiCommerce\Model\Feed\AttributeValueReader;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;
use UpturnStudio\AiCommerce\Model\Feed\VariantAttributeProvider;

/**
 * The options a variant selects on its configurable parent, keyed by the option's storefront label in lower case,
 * e.g. {"color": "Black", "size": "10"}.
 */
class VariantOptions implements ResolverInterface
{
    /**
     * @param VariantAttributeProvider $variantAttributes
     * @param AttributeValueReader $attributeValueReader
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly VariantAttributeProvider $variantAttributes,
        private readonly AttributeValueReader $attributeValueReader,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Configurable Options (variants only)');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['variant_dict'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        if ($context->parent === null) {
            return [];
        }
        $storeId = (int) $context->store->getId();
        $options = [];
        foreach ($this->variantAttributes->getForParent((int) $context->parent->getId()) as $variantAttribute) {
            $code = $variantAttribute['attribute_code'];
            $value = $this->attributeValueReader->read($context->product, $code);
            if ($value === '') {
                continue;
            }
            $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);
            $label = (string) ($attribute->getStoreLabel($storeId) ?: $attribute->getFrontendLabel() ?: $code);
            $options[mb_strtolower(trim($label))] = $value;
        }

        return $options;
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;
use UpturnStudio\AiCommerce\Model\Feed\Resolver\ResolverPool;
use UpturnStudio\AiCommerce\Model\Feed\ValueResolver;

/**
 * Where a mapped field takes its value from: a typed value, a template, a built-in source, a product attribute or
 * a category attribute.
 */
class MappingSource implements OptionSourceInterface
{
    /**
     * @param ResolverPool $resolverPool
     * @param CollectionFactory $attributeCollectionFactory
     * @param CategoryAttribute $categoryAttributes
     */
    public function __construct(
        private readonly ResolverPool $resolverPool,
        private readonly CollectionFactory $attributeCollectionFactory,
        private readonly CategoryAttribute $categoryAttributes
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $builtIn = [];
        foreach ($this->resolverPool->getAll() as $code => $resolver) {
            $builtIn[] = ['value' => ValueResolver::SOURCE_RESOLVER . ':' . $code, 'label' => $resolver->getLabel()];
        }

        $attributes = [];
        $collection = $this->attributeCollectionFactory->create();
        $collection->addVisibleFilter()->setOrder('frontend_label', 'ASC');
        foreach ($collection as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            $attributes[] = [
                'value' => ValueResolver::SOURCE_ATTRIBUTE . ':' . $code,
                'label' => ($attribute->getFrontendLabel() ?: $code) . ' [' . $code . ']',
            ];
        }

        $categoryAttributes = [];
        foreach ($this->categoryAttributes->toOptionArray() as $option) {
            $categoryAttributes[] = [
                'value' => ValueResolver::SOURCE_CATEGORY . ':' . $option['value'],
                'label' => $option['label'],
            ];
        }

        return [
            ['value' => ValueResolver::SOURCE_STATIC, 'label' => __('Typed value (same for every item)')],
            ['value' => ValueResolver::SOURCE_TEMPLATE, 'label' => __('Template')],
            ['label' => __('Built-in'), 'value' => $builtIn],
            ['label' => __('Product attributes'), 'value' => $attributes],
            ['label' => __('Category attributes (deepest category)'), 'value' => $categoryAttributes],
        ];
    }
}

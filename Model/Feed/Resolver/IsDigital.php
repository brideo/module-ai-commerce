<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * "true" for virtual and downloadable products, "false" for everything else.
 */
class IsDigital implements ResolverInterface
{
    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('Digital (virtual or downloadable type)');
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return ['is_digital'];
    }

    /**
     * @inheritdoc
     */
    public function resolve(ProductContext $context): array
    {
        return [in_array($context->product->getTypeId(), ['virtual', 'downloadable'], true) ? 'true' : 'false'];
    }
}

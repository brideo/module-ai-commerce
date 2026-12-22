<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Resolver;

use UpturnStudio\AiCommerce\Model\Feed\ProductContext;

/**
 * A built-in mapping source that computes a value instead of reading one attribute.
 */
interface ResolverInterface
{
    /**
     * Label shown in the mapping editor.
     *
     * @return string
     */
    public function getLabel(): string;

    /**
     * Codes of the feed fields this source can fill.
     *
     * @return string[]
     */
    public function getFields(): array;

    /**
     * Values for the item: a list of strings, or a key => value map for map fields. Empty when there is nothing
     * to write.
     *
     * @param ProductContext $context
     * @return array<int|string, string>
     */
    public function resolve(ProductContext $context): array;
}

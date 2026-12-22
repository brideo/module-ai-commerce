<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;

/**
 * Starting mapping for a new feed, taken from the defaults declared with each field.
 */
class DefaultMappingProvider
{
    /**
     * @param FieldPool $fieldPool
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly FieldPool $fieldPool,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * Mapping rows for every field with a usable default source.
     *
     * @return array[]
     */
    public function get(): array
    {
        $rows = [];
        foreach ($this->fieldPool->getAll() as $code => $definition) {
            $source = (string) ($definition['default_source'] ?? '');
            if ($source === '' || !$this->isUsable($source)) {
                continue;
            }
            $rows[] = [
                'field' => $code,
                'source' => $source,
                'value' => (string) ($definition['default_value'] ?? ''),
                'fallback' => '',
                'use_parent' => empty($definition['default_use_parent']) ? '0' : '1',
            ];
        }

        return $rows;
    }

    /**
     * Attribute sources only apply when the store actually has that product attribute.
     *
     * @param string $source
     * @return bool
     */
    private function isUsable(string $source): bool
    {
        $prefix = ValueResolver::SOURCE_ATTRIBUTE . ':';
        if (!str_starts_with($source, $prefix)) {
            return true;
        }

        return (bool) $this->eavConfig->getAttribute(Product::ENTITY, substr($source, strlen($prefix)))->getId();
    }
}

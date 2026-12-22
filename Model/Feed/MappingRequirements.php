<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * Works out which product attributes a mapping needs loaded, including the ones built-in sources read.
 */
class MappingRequirements
{
    /**
     * Built-in sources that read the attributes configurable products vary by.
     */
    private const VARIANT_RESOLVERS = ['url', 'variant_dict'];

    /**
     * @param ValueResolver $valueResolver
     * @param VariantAttributeProvider $variantAttributes
     */
    public function __construct(
        private readonly ValueResolver $valueResolver,
        private readonly VariantAttributeProvider $variantAttributes
    ) {
    }

    /**
     * Product attribute codes to load for the mapping.
     *
     * @param array<int, array<string, mixed>> $mapping
     * @return string[]
     */
    public function getProductAttributeCodes(array $mapping): array
    {
        $codes = $this->valueResolver->getAttributeCodes($mapping);
        foreach (self::VARIANT_RESOLVERS as $resolver) {
            if ($this->valueResolver->usesResolver($mapping, $resolver)) {
                $codes = array_merge($codes, $this->variantAttributes->getAllCodes());
                break;
            }
        }

        return array_values(array_unique($codes));
    }
}

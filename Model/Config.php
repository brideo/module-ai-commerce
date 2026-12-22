<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Typed accessors for the module's configuration and the store settings feeds read.
 */
class Config
{
    public const XML_PATH_BATCH_SIZE = 'upturnstudio_aicommerce/generation/batch_size';
    public const XML_PATH_SHARE_SAMPLES = 'upturnstudio_aicommerce/ai_mapping/share_samples';
    public const XML_PATH_EXCLUDED_ATTRIBUTES = 'upturnstudio_aicommerce/ai_mapping/excluded_attributes';
    public const XML_PATH_WEIGHT_UNIT = 'general/locale/weight_unit';
    public const XML_PATH_STORE_NAME = 'general/store_information/name';
    public const XML_PATH_STORE_COUNTRY = 'general/store_information/country_id';
    public const XML_PATH_DEFAULT_COUNTRY = 'general/country/default';

    private const DEFAULT_BATCH_SIZE = 500;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Chunk size used while a feed is written.
     *
     * @return int
     */
    public function getBatchSize(): int
    {
        $value = (int) $this->scopeConfig->getValue(self::XML_PATH_BATCH_SIZE);

        return $value > 0 ? $value : self::DEFAULT_BATCH_SIZE;
    }

    /**
     * Weight unit of the store as the feed writes it: kg or lb.
     *
     * @param int $storeId
     * @return string
     */
    public function getWeightUnit(int $storeId): string
    {
        $unit = (string) $this->scopeConfig->getValue(self::XML_PATH_WEIGHT_UNIT, ScopeInterface::SCOPE_STORE, $storeId);

        return $unit === 'kgs' ? 'kg' : 'lb';
    }

    /**
     * Store name from Store Information, empty when not set.
     *
     * @param int $storeId
     * @return string
     */
    public function getStoreName(int $storeId): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::XML_PATH_STORE_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    /**
     * Store country from Store Information, falling back to the default country.
     *
     * @param int $storeId
     * @return string
     */
    public function getStoreCountry(int $storeId): string
    {
        foreach ([self::XML_PATH_STORE_COUNTRY, self::XML_PATH_DEFAULT_COUNTRY] as $path) {
            $country = strtoupper(trim((string) $this->scopeConfig->getValue(
                $path,
                ScopeInterface::SCOPE_STORE,
                $storeId
            )));
            if ($country !== '') {
                return $country;
            }
        }

        return '';
    }

    /**
     * Whether "Map with AI" may read example attribute values.
     *
     * @return bool
     */
    public function isSampleSharingAllowed(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_SHARE_SAMPLES);
    }

    /**
     * Attribute codes whose values are never sent to the AI provider.
     *
     * @return string[]
     */
    public function getExcludedAttributeCodes(): array
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_EXCLUDED_ATTRIBUTES);

        return array_values(array_filter(array_map(
            static fn (string $code): string => strtolower(trim($code)),
            explode(',', $value)
        )));
    }
}

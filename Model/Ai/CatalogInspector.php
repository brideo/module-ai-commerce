<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\AiCommerce\Model\Config;
use UpturnStudio\AiCommerce\Model\Feed\AttributeValueReader;
use UpturnStudio\AiCommerce\Model\Feed\ValueSanitizer;
use UpturnStudio\AiCommerce\Model\Source\CategoryAttribute;

/**
 * The catalogue facts "Map with AI" may see: attribute codes and labels, a few sample values, and the store's name,
 * address, country and currency. Nothing about customers, orders or configuration secrets.
 */
class CatalogInspector
{
    public const ENTITY_PRODUCT = 'product';
    public const ENTITY_CATEGORY = 'category';

    public const MAX_CODES_PER_CALL = 15;
    private const SAMPLE_POOL = 60;
    private const SAMPLES_PER_ATTRIBUTE = 3;
    private const SAMPLE_LENGTH = 120;
    private const MAX_ATTRIBUTES = 600;
    private const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,59}$/';

    /**
     * @param AttributeCollectionFactory $attributeCollectionFactory
     * @param ProductCollectionFactory $productCollectionFactory
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param CategoryAttribute $categoryAttributes
     * @param EavConfig $eavConfig
     * @param StoreManagerInterface $storeManager
     * @param AttributeValueReader $attributeValueReader
     * @param ValueSanitizer $sanitizer
     * @param Config $config
     */
    public function __construct(
        private readonly AttributeCollectionFactory $attributeCollectionFactory,
        private readonly ProductCollectionFactory $productCollectionFactory,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly CategoryAttribute $categoryAttributes,
        private readonly EavConfig $eavConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly AttributeValueReader $attributeValueReader,
        private readonly ValueSanitizer $sanitizer,
        private readonly Config $config
    ) {
    }

    /**
     * Product attributes shown in the admin, with their input type.
     *
     * @return array<int, array{code: string, label: string, input: string, has_options: bool}>
     */
    public function getProductAttributes(): array
    {
        $collection = $this->attributeCollectionFactory->create();
        $collection->addVisibleFilter()->setOrder('attribute_code', 'ASC')->setPageSize(self::MAX_ATTRIBUTES);

        $attributes = [];
        foreach ($collection as $attribute) {
            $input = (string) $attribute->getFrontendInput();
            $attributes[] = [
                'code' => (string) $attribute->getAttributeCode(),
                'label' => (string) ($attribute->getFrontendLabel() ?: $attribute->getAttributeCode()),
                'input' => $input,
                'has_options' => in_array($input, ['select', 'multiselect', 'swatch_visual', 'swatch_text'], true),
            ];
        }

        return $attributes;
    }

    /**
     * Category attributes that describe the category's content.
     *
     * @return array<int, array{code: string, label: string}>
     */
    public function getCategoryAttributes(): array
    {
        return array_map(
            static fn (array $option): array => ['code' => $option['value'], 'label' => $option['label']],
            $this->categoryAttributes->toOptionArray()
        );
    }

    /**
     * Up to three distinct example values per attribute, from enabled products or active categories of the store.
     *
     * @param string $entity product or category
     * @param string[] $codes
     * @param int $storeId
     * @return array<string, array{filled: int, of: int, examples: string[]}|string> Code => samples, or why there are none
     */
    public function getSamples(string $entity, array $codes, int $storeId): array
    {
        if (!$this->config->isSampleSharingAllowed()) {
            return array_fill_keys(array_map('strval', $codes), 'sample values are turned off by the store');
        }
        $entityType = $entity === self::ENTITY_CATEGORY ? Category::ENTITY : Product::ENTITY;
        $excluded = $this->config->getExcludedAttributeCodes();

        $result = [];
        $readable = [];
        foreach (array_slice(array_values(array_unique($codes)), 0, self::MAX_CODES_PER_CALL) as $code) {
            $code = (string) $code;
            if (!preg_match(self::CODE_PATTERN, $code)
                || !$this->eavConfig->getAttribute($entityType, $code)->getId()
            ) {
                $result[$code] = 'not an attribute';
            } elseif (in_array($code, $excluded, true)) {
                $result[$code] = 'withheld by the store';
            } else {
                $readable[] = $code;
            }
        }
        if (!$readable) {
            return $result;
        }

        $entities = $entity === self::ENTITY_CATEGORY
            ? $this->loadCategories($readable, $storeId)
            : $this->loadProducts($readable, $storeId);

        foreach ($readable as $code) {
            $examples = [];
            $filled = 0;
            foreach ($entities as $item) {
                $value = $this->readValue($item, $code);
                if ($value === '') {
                    continue;
                }
                $filled++;
                if (count($examples) < self::SAMPLES_PER_ATTRIBUTE && !in_array($value, $examples, true)) {
                    $examples[] = $value;
                }
            }
            $result[$code] = ['filled' => $filled, 'of' => count($entities), 'examples' => $examples];
        }

        return $result;
    }

    /**
     * The store's public details.
     *
     * @param int $storeId
     * @return array<string, string>
     */
    public function getStoreContext(int $storeId): array
    {
        $store = $this->storeManager->getStore($storeId);

        return [
            'store_name' => $this->config->getStoreName($storeId) ?: (string) $store->getName(),
            'home_page' => (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK),
            'country' => $this->config->getStoreCountry($storeId),
            'currency' => (string) $store->getCurrentCurrencyCode(),
            'weight_unit' => $this->config->getWeightUnit($storeId),
        ];
    }

    /**
     * @param string[] $codes
     * @param int $storeId
     * @return Product[]
     */
    private function loadProducts(array $codes, int $storeId): array
    {
        $collection = $this->productCollectionFactory->create();
        $collection->setStoreId($storeId)
            ->addStoreFilter($storeId)
            ->addAttributeToSelect($codes)
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setOrder('entity_id', 'DESC')
            ->setPageSize(self::SAMPLE_POOL)
            ->setCurPage(1);

        return array_values($collection->getItems());
    }

    /**
     * @param string[] $codes
     * @param int $storeId
     * @return Category[]
     */
    private function loadCategories(array $codes, int $storeId): array
    {
        $rootId = (int) $this->storeManager->getStore($storeId)->getRootCategoryId();
        $collection = $this->categoryCollectionFactory->create();
        $collection->setStoreId($storeId)
            ->addAttributeToSelect($codes)
            ->addAttributeToFilter('is_active', 1)
            ->addFieldToFilter('path', ['like' => '1/' . $rootId . '/%'])
            ->setPageSize(self::SAMPLE_POOL)
            ->setCurPage(1);

        return array_values($collection->getItems());
    }

    /**
     * An attribute value as short plain text.
     *
     * @param Product|Category $entity
     * @param string $code
     * @return string
     */
    private function readValue(Product|Category $entity, string $code): string
    {
        if ($entity instanceof Product) {
            $value = $this->attributeValueReader->read($entity, $code);
        } else {
            $raw = $entity->getData($code);
            $value = is_scalar($raw) ? (string) $raw : '';
            $attribute = $this->eavConfig->getAttribute(Category::ENTITY, $code);
            if ($value !== '' && $attribute->usesSource()) {
                $text = $attribute->getSource()->getOptionText($value);
                $value = is_array($text) ? implode(', ', $text) : (string) $text;
            }
        }

        return $this->sanitizer->clean($value, self::SAMPLE_LENGTH);
    }
}

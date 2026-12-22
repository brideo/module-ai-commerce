<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads a category attribute for a product: from its deepest active category in the store, walking up to the
 * parent categories when that one has no value.
 *
 * Values are loaded once per store and attribute set, then cached, so a feed run costs one category query.
 */
class CategoryAttributeReader
{
    /**
     * @var array<int, array<int, array{level: int, parents: int[], values: array<string, string>}>>
     */
    private array $categories = [];

    /**
     * @var array<int, string[]> Store ID => attribute codes loaded so far
     */
    private array $loadedCodes = [];

    /**
     * @param CollectionFactory $collectionFactory
     * @param StoreManagerInterface $storeManager
     * @param EavConfig $eavConfig
     * @param ValueSanitizer $sanitizer
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly EavConfig $eavConfig,
        private readonly ValueSanitizer $sanitizer
    ) {
    }

    /**
     * Load the given attributes for every active category of the store, so read() needs no further queries.
     *
     * @param string[] $codes
     * @param int $storeId
     * @return void
     */
    public function preload(array $codes, int $storeId): void
    {
        $missing = array_diff($codes, $this->loadedCodes[$storeId] ?? []);
        if (!$missing) {
            return;
        }
        $this->loadedCodes[$storeId] = array_values(array_unique(array_merge(
            $this->loadedCodes[$storeId] ?? [],
            $missing
        )));
        $this->categories[$storeId] = $this->load($this->loadedCodes[$storeId], $storeId);
    }

    /**
     * The attribute's value for the deepest of the categories that has one, or an empty string.
     *
     * @param string $code
     * @param int[] $categoryIds
     * @param int $storeId
     * @return string
     */
    public function read(string $code, array $categoryIds, int $storeId): string
    {
        if ($code === '' || !$categoryIds) {
            return '';
        }
        $this->preload([$code], $storeId);
        $categories = $this->categories[$storeId] ?? [];

        $known = array_filter(array_unique(array_map('intval', $categoryIds)), static fn (int $id): bool
            => isset($categories[$id]));
        usort($known, static fn (int $a, int $b): int => $categories[$b]['level'] <=> $categories[$a]['level']);

        foreach ($known as $categoryId) {
            foreach ([$categoryId, ...$categories[$categoryId]['parents']] as $id) {
                $value = $categories[$id]['values'][$code] ?? '';
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    /**
     * Active categories under the store's root with the given attribute values as text.
     *
     * @param string[] $codes
     * @param int $storeId
     * @return array<int, array{level: int, parents: int[], values: array<string, string>}>
     */
    private function load(array $codes, int $storeId): array
    {
        $codes = array_values(array_filter(
            $codes,
            fn (string $code): bool => (bool) $this->eavConfig->getAttribute(Category::ENTITY, $code)->getId()
        ));
        $rootId = (int) $this->storeManager->getStore($storeId)->getRootCategoryId();
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addAttributeToSelect($codes)
            ->addAttributeToFilter('is_active', 1)
            ->addFieldToFilter('path', ['like' => '1/' . $rootId . '/%']);

        $categories = [];
        foreach ($collection as $category) {
            /** @var Category $category */
            $values = [];
            foreach ($codes as $code) {
                $values[$code] = $this->readValue($category, $code);
            }
            // Ancestors from nearest to farthest, without the tree root and the store root.
            $parents = array_reverse(array_map('intval', array_slice(explode('/', (string) $category->getPath()), 2, -1)));
            $categories[(int) $category->getId()] = [
                'level' => (int) $category->getLevel(),
                'parents' => $parents,
                'values' => $values,
            ];
        }

        return $categories;
    }

    /**
     * One category attribute as clean text, with option IDs turned into labels.
     *
     * @param Category $category
     * @param string $code
     * @return string
     */
    private function readValue(Category $category, string $code): string
    {
        $value = $category->getData($code);
        if ($value === null || $value === '' || is_array($value) || is_object($value)) {
            return '';
        }
        $attribute = $this->eavConfig->getAttribute(Category::ENTITY, $code);
        if ($attribute->usesSource()) {
            $text = $attribute->getSource()->getOptionText($value);
            $value = is_array($text) ? implode(', ', $text) : (string) $text;
        }

        return $this->sanitizer->clean((string) $value);
    }
}

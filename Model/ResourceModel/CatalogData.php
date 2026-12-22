<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\ResourceModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;

/**
 * Catalog lookups that are cheaper as one query per batch than through models.
 */
class CatalogData
{
    /**
     * @param ResourceConnection $resource
     * @param MetadataPool $metadataPool
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool
    ) {
    }

    /**
     * Configurable parent entity IDs of each child, keyed by child entity ID.
     *
     * @param int[] $childIds
     * @return array<int, int[]>
     */
    public function getParentIdsByChildIds(array $childIds): array
    {
        if (!$childIds) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $linkField = $this->getLinkField();
        $select = $connection->select()
            ->from(['l' => $this->resource->getTableName('catalog_product_super_link')], ['product_id'])
            ->join(
                ['e' => $this->resource->getTableName('catalog_product_entity')],
                'e.' . $linkField . ' = l.parent_id',
                ['parent_entity_id' => 'entity_id']
            )
            ->where('l.product_id IN (?)', $childIds, \Zend_Db::INT_TYPE)
            ->order('e.entity_id ASC');

        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['product_id']][] = (int) $row['parent_entity_id'];
        }

        return $result;
    }

    /**
     * Category IDs of each product, keyed by product ID.
     *
     * @param int[] $productIds
     * @return array<int, int[]>
     */
    public function getCategoryIdsByProductIds(array $productIds): array
    {
        if (!$productIds) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('catalog_category_product'), ['product_id', 'category_id'])
            ->where('product_id IN (?)', $productIds, \Zend_Db::INT_TYPE);

        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['product_id']][] = (int) $row['category_id'];
        }

        return $result;
    }

    /**
     * The given categories and every category beneath them.
     *
     * @param int[] $categoryIds
     * @return int[]
     */
    public function expandCategoryIds(array $categoryIds): array
    {
        $categoryIds = array_values(array_unique(array_map('intval', $categoryIds)));
        if (!$categoryIds) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $conditions = [$connection->quoteInto('entity_id IN (?)', $categoryIds, \Zend_Db::INT_TYPE)];
        foreach ($categoryIds as $categoryId) {
            $conditions[] = $connection->quoteInto('path LIKE ?', '%/' . $categoryId . '/%');
        }
        $select = $connection->select()
            ->from($this->resource->getTableName('catalog_category_entity'), ['entity_id'])
            ->where(implode(' OR ', $conditions));

        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * The attributes each configurable parent varies by, in storefront order, keyed by parent entity ID.
     *
     * @param int[] $parentIds
     * @return array<int, array<int, array{attribute_id: int, attribute_code: string}>>
     */
    public function getVariantAttributesByParentIds(array $parentIds): array
    {
        if (!$parentIds) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['s' => $this->resource->getTableName('catalog_product_super_attribute')], ['attribute_id'])
            ->join(
                ['e' => $this->resource->getTableName('catalog_product_entity')],
                'e.' . $this->getLinkField() . ' = s.product_id',
                ['parent_id' => 'entity_id']
            )
            ->join(
                ['a' => $this->resource->getTableName('eav_attribute')],
                'a.attribute_id = s.attribute_id',
                ['attribute_code']
            )
            ->where('e.entity_id IN (?)', $parentIds, \Zend_Db::INT_TYPE)
            ->order(['e.entity_id ASC', 's.position ASC']);

        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['parent_id']][] = [
                'attribute_id' => (int) $row['attribute_id'],
                'attribute_code' => (string) $row['attribute_code'],
            ];
        }

        return $result;
    }

    /**
     * Codes of every attribute any configurable product varies by.
     *
     * @return string[]
     */
    public function getAllVariantAttributeCodes(): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->distinct()
            ->from(['s' => $this->resource->getTableName('catalog_product_super_attribute')], [])
            ->join(
                ['a' => $this->resource->getTableName('eav_attribute')],
                'a.attribute_id = s.attribute_id',
                ['attribute_code']
            );

        return array_map('strval', $connection->fetchCol($select));
    }

    /**
     * Approved review count and average rating (0-100) per product for a store view.
     *
     * @param int[] $productIds
     * @param int $storeId
     * @return array<int, array{count: int, rating: int}>
     */
    public function getReviewSummaries(array $productIds, int $storeId): array
    {
        if (!$productIds) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(
                ['s' => $this->resource->getTableName('review_entity_summary')],
                ['entity_pk_value', 'reviews_count', 'rating_summary']
            )
            ->join(
                ['t' => $this->resource->getTableName('review_entity')],
                't.entity_id = s.entity_type',
                []
            )
            ->where('t.entity_code = ?', 'product')
            ->where('s.store_id = ?', $storeId, \Zend_Db::INT_TYPE)
            ->where('s.entity_pk_value IN (?)', $productIds, \Zend_Db::INT_TYPE);

        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['entity_pk_value']] = [
                'count' => (int) $row['reviews_count'],
                'rating' => (int) $row['rating_summary'],
            ];
        }

        return $result;
    }

    /**
     * Column products are linked by: entity_id, or row_id where content staging is installed.
     *
     * @return string
     */
    private function getLinkField(): string
    {
        return $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
    }
}

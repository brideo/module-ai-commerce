<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Management;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\Feed\CategoryAttributeReader;
use UpturnStudio\AiCommerce\Model\Feed\FeedFiltersBuilder;
use UpturnStudio\AiCommerce\Model\Feed\Generator;
use UpturnStudio\AiCommerce\Model\Feed\ItemBuilder;
use UpturnStudio\AiCommerce\Model\Feed\ListingRules;
use UpturnStudio\AiCommerce\Model\Feed\MappingRequirements;
use UpturnStudio\AiCommerce\Model\Feed\ProductBatchLoader;
use UpturnStudio\AiCommerce\Model\Feed\ProductContext;
use UpturnStudio\AiCommerce\Model\Feed\Stock\SalabilityProvider;
use UpturnStudio\AiCommerce\Model\Feed\ValueResolver;
use UpturnStudio\AiCommerce\Model\FeedRepository;
use UpturnStudio\AiCommerce\Model\ResourceModel\CatalogData;

/**
 * Shows what a feed would write for one SKU, and why it would be left out, without writing the file.
 */
class ItemPreviewService
{
    /**
     * @param FeedRepository $feedRepository
     * @param StoreManagerInterface $storeManager
     * @param Emulation $emulation
     * @param ProductResource $productResource
     * @param ProductBatchLoader $batchLoader
     * @param CatalogData $catalogData
     * @param SalabilityProvider $salabilityProvider
     * @param ValueResolver $valueResolver
     * @param MappingRequirements $requirements
     * @param CategoryAttributeReader $categoryAttributeReader
     * @param ItemBuilder $itemBuilder
     * @param FeedFiltersBuilder $filtersBuilder
     * @param ListingRules $listingRules
     * @param State $appState
     */
    public function __construct(
        private readonly FeedRepository $feedRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly ProductResource $productResource,
        private readonly ProductBatchLoader $batchLoader,
        private readonly CatalogData $catalogData,
        private readonly SalabilityProvider $salabilityProvider,
        private readonly ValueResolver $valueResolver,
        private readonly MappingRequirements $requirements,
        private readonly CategoryAttributeReader $categoryAttributeReader,
        private readonly ItemBuilder $itemBuilder,
        private readonly FeedFiltersBuilder $filtersBuilder,
        private readonly ListingRules $listingRules,
        private readonly State $appState
    ) {
    }

    /**
     * The item the feed would write for the SKU.
     *
     * @param int $feedId
     * @param string $sku
     * @return array{sku: string, listed: bool, reason: string|null, missing: string[], item: array<string, mixed>}
     * @throws NoSuchEntityException When the feed does not exist
     */
    public function preview(int $feedId, string $sku): array
    {
        $feed = $this->feedRepository->getById($feedId);
        $storeId = $feed->getStoreId();

        return $this->appState->emulateAreaCode(Area::AREA_FRONTEND, function () use ($storeId, $feed, $sku) {
            $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
            try {
                return $this->build($feed, trim($sku));
            } finally {
                $this->emulation->stopEnvironmentEmulation();
            }
        });
    }

    /**
     * @param Feed $feed
     * @param string $sku
     * @return array{sku: string, listed: bool, reason: string|null, missing: string[], item: array<string, mixed>}
     */
    private function build(Feed $feed, string $sku): array
    {
        $storeId = $feed->getStoreId();
        $store = $this->storeManager->getStore($storeId);
        $mapping = $feed->getMapping();
        $productId = (int) $this->productResource->getIdBySku($sku);
        if (!$productId) {
            return $this->result($sku, 'No product has this SKU.');
        }

        $attributeCodes = $this->requirements->getProductAttributeCodes($mapping);
        $withGallery = $this->valueResolver->usesResolver($mapping, 'additional_images');
        $this->categoryAttributeReader->preload($this->valueResolver->getCategoryAttributeCodes($mapping), $storeId);
        $product = $this->batchLoader->loadByIds($storeId, [$productId], $attributeCodes, $withGallery)[$productId]
            ?? null;
        if ($product === null) {
            return $this->result($sku, 'It is disabled or not assigned to the feed\'s website.');
        }
        $sku = (string) $product->getSku();

        $filters = $this->filtersBuilder->build($feed);
        if ($product->getTypeId() === 'configurable') {
            return $this->result($sku, 'Configurable products are listed through their variants; preview a variant.');
        }
        if (!in_array($product->getTypeId(), $filters->typeIds, true)) {
            return $this->result($sku, 'Its product type is not one the feed includes.');
        }
        if ($filters->attributeSetIds
            && !in_array((int) $product->getAttributeSetId(), $filters->attributeSetIds, true)
        ) {
            return $this->result($sku, 'Its attribute set is not one the feed includes.');
        }

        $parent = $this->findParent($productId, $storeId, $attributeCodes, $withGallery);
        $categoryIds = $this->catalogData->getCategoryIdsByProductIds(array_filter([$productId, $parent?->getId()]));
        $salable = in_array($product->getTypeId(), Generator::COMPOSITE_TYPES, true)
            ? (bool) $product->isSalable()
            : ($this->salabilityProvider->getSalableMap([$sku], (int) $store->getWebsiteId())[mb_strtolower($sku)]
                ?? false);

        $context = new ProductContext(
            $product,
            $parent,
            $store,
            $feed,
            $salable,
            array_merge($categoryIds[$productId] ?? [], $parent ? ($categoryIds[(int) $parent->getId()] ?? []) : [])
        );
        $result = $this->itemBuilder->build($context, $mapping);
        $reason = $this->listingRules->getExclusionReason($context, $filters);
        if ($reason === null && !$result->isListable()) {
            $reason = 'Required fields have no value: ' . implode(', ', $result->missing) . '.';
        }

        return $this->result($sku, $reason, $result->values, $result->missing);
    }

    /**
     * @param int $productId
     * @param int $storeId
     * @param string[] $attributeCodes
     * @param bool $withGallery
     * @return Product|null
     */
    private function findParent(int $productId, int $storeId, array $attributeCodes, bool $withGallery): ?Product
    {
        $parentIds = $this->catalogData->getParentIdsByChildIds([$productId])[$productId] ?? [];
        $parents = $this->batchLoader->loadByIds($storeId, $parentIds, $attributeCodes, $withGallery);
        foreach ($parentIds as $parentId) {
            if (isset($parents[$parentId])) {
                return $parents[$parentId];
            }
        }

        return null;
    }

    /**
     * @param string $sku
     * @param string|null $reason
     * @param array<string, mixed> $item
     * @param string[] $missing
     * @return array{sku: string, listed: bool, reason: string|null, missing: string[], item: array<string, mixed>}
     */
    private function result(string $sku, ?string $reason, array $item = [], array $missing = []): array
    {
        return ['sku' => $sku, 'listed' => $reason === null, 'reason' => $reason, 'missing' => $missing, 'item' => $item];
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Area;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\AiCommerce\Model\Config;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\Feed\Stock\SalabilityProvider;
use UpturnStudio\AiCommerce\Model\Feed\Writer\WriterPool;
use UpturnStudio\AiCommerce\Model\ResourceModel\CatalogData;

/**
 * Writes a feed's file.
 *
 * Products are read in chunks and streamed to a temporary file, which replaces the public file only once the
 * whole feed has been written, so OpenAI never fetches a partial feed.
 */
class Generator
{
    public const DEFAULT_TYPES = ['simple', 'virtual', 'downloadable'];

    /**
     * Types whose stock is derived from their children rather than their own source items.
     */
    public const COMPOSITE_TYPES = ['bundle', 'grouped'];

    private const PARENT_CACHE_LIMIT = 1000;

    /**
     * @var array<int, Product|false> Parent entity ID => product, or false when it is disabled or not in the store
     */
    private array $parents = [];

    /**
     * @param StoreManagerInterface $storeManager
     * @param Emulation $emulation
     * @param Filesystem $filesystem
     * @param Config $config
     * @param ProductBatchLoader $batchLoader
     * @param CatalogData $catalogData
     * @param SalabilityProvider $salabilityProvider
     * @param ValueResolver $valueResolver
     * @param ItemBuilder $itemBuilder
     * @param WriterPool $writerPool
     * @param FieldPool $fieldPool
     * @param FeedFiltersBuilder $filtersBuilder
     * @param ListingRules $listingRules
     * @param MappingRequirements $requirements
     * @param CategoryAttributeReader $categoryAttributeReader
     * @param VariantAttributeProvider $variantAttributes
     * @param ReviewSummaryProvider $reviewSummaries
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation,
        private readonly Filesystem $filesystem,
        private readonly Config $config,
        private readonly ProductBatchLoader $batchLoader,
        private readonly CatalogData $catalogData,
        private readonly SalabilityProvider $salabilityProvider,
        private readonly ValueResolver $valueResolver,
        private readonly ItemBuilder $itemBuilder,
        private readonly WriterPool $writerPool,
        private readonly FieldPool $fieldPool,
        private readonly FeedFiltersBuilder $filtersBuilder,
        private readonly ListingRules $listingRules,
        private readonly MappingRequirements $requirements,
        private readonly CategoryAttributeReader $categoryAttributeReader,
        private readonly VariantAttributeProvider $variantAttributes,
        private readonly ReviewSummaryProvider $reviewSummaries
    ) {
    }

    /**
     * Generate the feed file.
     *
     * @param Feed $feed
     * @return GenerationResult
     */
    public function generate(Feed $feed): GenerationResult
    {
        $store = $this->storeManager->getStore($feed->getStoreId());
        $this->reset();

        $this->emulation->startEnvironmentEmulation((int) $store->getId(), Area::AREA_FRONTEND, true);
        try {
            return $this->write($feed, $store);
        } finally {
            $this->emulation->stopEnvironmentEmulation();
            $this->reset();
        }
    }

    /**
     * Field codes a feed with this mapping can write, in feed order. CSV uses them as its header.
     *
     * @param array<int, array<string, mixed>> $mapping
     * @return string[]
     */
    public function getColumns(array $mapping): array
    {
        $mapped = array_flip(array_column($mapping, 'field'));
        if (isset($mapped['dimensions'])) {
            // The structured object replaces the separate fields.
            unset($mapped['length'], $mapped['width'], $mapped['height'], $mapped['dimensions_unit']);
        }

        return array_values(array_filter(
            array_keys($this->fieldPool->getAll()),
            static fn (string $code): bool => isset($mapped[$code])
        ));
    }

    /**
     * Stream every matching product into the feed file.
     *
     * @param Feed $feed
     * @param StoreInterface $store
     * @return GenerationResult
     */
    private function write(Feed $feed, StoreInterface $store): GenerationResult
    {
        $storeId = (int) $store->getId();
        $mapping = $feed->getMapping();
        $filters = $this->filtersBuilder->build($feed);
        $attributeCodes = $this->requirements->getProductAttributeCodes($mapping);
        $withGallery = $this->valueResolver->usesResolver($mapping, 'additional_images');
        $this->categoryAttributeReader->preload($this->valueResolver->getCategoryAttributeCodes($mapping), $storeId);
        $batchSize = $this->config->getBatchSize();
        $writer = $this->writerPool->get($feed->getFormat());
        $columns = $this->getColumns($mapping);

        $mediaDirectory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        $finalPath = $feed->getRelativePath();
        $temporaryPath = $finalPath . '.tmp';
        $mediaDirectory->create(Feed::DIRECTORY);
        $stream = $mediaDirectory->openFile($temporaryPath, 'w');

        $written = 0;
        $skipped = 0;
        $missingFields = [];
        $lastId = 0;
        try {
            $stream->write($writer->start($columns));
            do {
                $products = $this->batchLoader->loadAfter(
                    $storeId,
                    $lastId,
                    $batchSize,
                    $filters->typeIds,
                    $filters->attributeSetIds,
                    $attributeCodes,
                    $withGallery
                );
                if (!$products) {
                    break;
                }
                $lastId = (int) end($products)->getId();

                $productIds = array_map(static fn (Product $product): int => (int) $product->getId(), $products);
                $parentIds = $this->catalogData->getParentIdsByChildIds($productIds);
                $allParentIds = array_values(array_unique(array_merge([], ...array_values($parentIds))));
                $this->loadParents($storeId, $allParentIds, $attributeCodes, $withGallery);
                $this->variantAttributes->prime($allParentIds);
                $this->reviewSummaries->prime(array_merge($productIds, $allParentIds), $storeId);
                $categories = $this->catalogData->getCategoryIdsByProductIds(array_merge($productIds, $allParentIds));
                $skus = array_map(static fn (Product $product): string => (string) $product->getSku(), $products);
                $salable = $this->salabilityProvider->getSalableMap($skus, (int) $store->getWebsiteId());

                $buffer = '';
                foreach ($products as $product) {
                    $parent = $this->pickParent($parentIds[(int) $product->getId()] ?? []);
                    $itemCategories = array_merge(
                        $categories[(int) $product->getId()] ?? [],
                        $parent ? ($categories[(int) $parent->getId()] ?? []) : []
                    );
                    $isSalable = in_array($product->getTypeId(), self::COMPOSITE_TYPES, true)
                        ? (bool) $product->isSalable()
                        : ($salable[mb_strtolower((string) $product->getSku())] ?? false);

                    $context = new ProductContext($product, $parent, $store, $feed, $isSalable, $itemCategories);
                    if ($this->listingRules->getExclusionReason($context, $filters) !== null) {
                        continue;
                    }
                    $result = $this->itemBuilder->build($context, $mapping);
                    if (!$result->isListable()) {
                        $skipped++;
                        foreach ($result->missing as $field) {
                            $missingFields[$field] = ($missingFields[$field] ?? 0) + 1;
                        }
                        continue;
                    }
                    $buffer .= $writer->writeItem($result->values, $columns);
                    $written++;
                }

                $stream->write($buffer);
                if (count($this->parents) > self::PARENT_CACHE_LIMIT) {
                    $this->parents = [];
                }
            } while (count($products) === $batchSize);
        } catch (\Throwable $e) {
            $stream->close();
            $mediaDirectory->delete($temporaryPath);
            throw $e;
        }

        $stream->close();
        $mediaDirectory->renameFile($temporaryPath, $finalPath);

        return new GenerationResult($written, $skipped, $missingFields);
    }

    /**
     * Load parents that are not cached yet.
     *
     * @param int $storeId
     * @param int[] $parentIds
     * @param string[] $attributeCodes
     * @param bool $withGallery
     * @return void
     */
    private function loadParents(int $storeId, array $parentIds, array $attributeCodes, bool $withGallery): void
    {
        $missing = array_values(array_filter(
            $parentIds,
            fn (int $id): bool => !array_key_exists($id, $this->parents)
        ));
        if (!$missing) {
            return;
        }
        $loaded = $this->batchLoader->loadByIds($storeId, $missing, $attributeCodes, $withGallery);
        foreach ($missing as $id) {
            $this->parents[$id] = $loaded[$id] ?? false;
        }
    }

    /**
     * First enabled parent, null when the product is not a variant.
     *
     * @param int[] $parentIds
     * @return Product|null
     */
    private function pickParent(array $parentIds): ?Product
    {
        foreach ($parentIds as $parentId) {
            if (!empty($this->parents[$parentId])) {
                return $this->parents[$parentId];
            }
        }

        return null;
    }

    /**
     * Forget what the last run cached.
     *
     * @return void
     */
    private function reset(): void
    {
        $this->parents = [];
        $this->variantAttributes->reset();
        $this->reviewSummaries->reset();
    }
}

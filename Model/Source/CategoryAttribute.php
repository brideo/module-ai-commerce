<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Source;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Category attributes that hold content a feed could use. Tree, layout and display settings are left out.
 */
class CategoryAttribute implements OptionSourceInterface
{
    /**
     * Category attributes that describe structure or presentation rather than the category itself.
     */
    private const EXCLUDED = [
        'all_children', 'available_sort_by', 'children', 'children_count', 'custom_apply_to_products',
        'custom_design', 'custom_design_from', 'custom_design_to', 'custom_layout_update',
        'custom_layout_update_file', 'custom_use_parent_settings', 'default_sort_by', 'display_mode',
        'filter_price_range', 'include_in_menu', 'is_active', 'is_anchor', 'landing_page', 'level', 'page_layout',
        'path', 'path_in_store', 'position', 'url_path',
    ];

    /**
     * @var array<int, array{value: string, label: string}>|null
     */
    private ?array $options = null;

    /**
     * @param CollectionFactory $collectionFactory
     * @param EavConfig $eavConfig
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        if ($this->options !== null) {
            return $this->options;
        }
        $collection = $this->collectionFactory->create();
        $collection->setEntityTypeFilter($this->eavConfig->getEntityType(Category::ENTITY))
            ->setOrder('frontend_label', 'ASC');

        $this->options = [];
        foreach ($collection as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            if (in_array($code, self::EXCLUDED, true)) {
                continue;
            }
            $this->options[] = [
                'value' => $code,
                'label' => ($attribute->getFrontendLabel() ?: $code) . ' [' . $code . ']',
            ];
        }

        return $this->options;
    }
}

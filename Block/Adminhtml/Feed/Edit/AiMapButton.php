<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Block\Adminhtml\Feed\Edit;

use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * "Map with AI" on a saved feed, for admins allowed to use it.
 */
class AiMapButton extends GenericButton implements ButtonProviderInterface
{
    /**
     * @inheritdoc
     */
    public function getButtonData(): array
    {
        if (!$this->getFeedId() || !$this->isAllowed('UpturnStudio_AiCommerce::ai_mapping')) {
            return [];
        }

        return [
            'label' => __('Map with AI'),
            'class' => 'action-secondary',
            'on_click' => sprintf(
                "deleteConfirm('%s', '%s', {\"data\": {}})",
                __('Ask the AI provider to suggest a mapping from your saved settings? It sees attribute codes, labels '
                    . 'and a few sample values. Unsaved changes on this page will be replaced, and nothing is saved '
                    . 'until you click Save.'),
                $this->getUrl('*/*/aiMap', ['feed_id' => $this->getFeedId()])
            ),
            'sort_order' => 25,
        ];
    }
}

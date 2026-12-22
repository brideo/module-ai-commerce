<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use UpturnStudio\AiCommerce\Model\Feed;

/**
 * Outcome of a feed generation run.
 */
class RunStatus implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Feed::STATUS_QUEUED, 'label' => __('Queued')],
            ['value' => Feed::STATUS_RUNNING, 'label' => __('Running')],
            ['value' => Feed::STATUS_SUCCESS, 'label' => __('Success')],
            ['value' => Feed::STATUS_ERROR, 'label' => __('Error')],
        ];
    }
}

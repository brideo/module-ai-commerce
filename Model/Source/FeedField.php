<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use UpturnStudio\AiCommerce\Model\Feed\FieldPool;

/**
 * OpenAI feed fields that can be mapped, required ones marked.
 */
class FeedField implements OptionSourceInterface
{
    /**
     * @param FieldPool $fieldPool
     */
    public function __construct(
        private readonly FieldPool $fieldPool
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->fieldPool->getAll() as $code => $definition) {
            $label = ($definition['label'] ?? $code) . ' [' . $code . ']';
            if (!empty($definition['required'])) {
                $label .= ' *';
            }
            $options[] = ['value' => $code, 'label' => $label];
        }

        return $options;
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use UpturnStudio\AiCommerce\Model\Feed\Writer\WriterPool;

/**
 * Feed file formats.
 */
class FileFormat implements OptionSourceInterface
{
    /**
     * @param WriterPool $writerPool
     */
    public function __construct(
        private readonly WriterPool $writerPool
    ) {
    }

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->writerPool->getAll() as $code => $writer) {
            $options[] = ['value' => $code, 'label' => $writer->getLabel()];
        }

        return $options;
    }
}

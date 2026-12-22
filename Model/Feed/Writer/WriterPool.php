<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Writer;

use Magento\Framework\Exception\LocalizedException;

/**
 * Feed file formats keyed by code, registered through di.xml.
 */
class WriterPool
{
    public const DEFAULT_FORMAT = 'jsonl';

    /**
     * @param WriterInterface[] $writers
     */
    public function __construct(
        private readonly array $writers = []
    ) {
    }

    /**
     * Writer for the format.
     *
     * @param string $format
     * @return WriterInterface
     * @throws LocalizedException When the format is not registered
     */
    public function get(string $format): WriterInterface
    {
        if (!isset($this->writers[$format])) {
            throw new LocalizedException(__('"%1" is not a feed format.', $format));
        }

        return $this->writers[$format];
    }

    /**
     * Whether the format is registered.
     *
     * @param string $format
     * @return bool
     */
    public function has(string $format): bool
    {
        return isset($this->writers[$format]);
    }

    /**
     * All writers keyed by format code.
     *
     * @return WriterInterface[]
     */
    public function getAll(): array
    {
        return $this->writers;
    }
}

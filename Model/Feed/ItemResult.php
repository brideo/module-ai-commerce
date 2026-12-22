<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * One feed item and the required fields it lacks.
 */
class ItemResult
{
    /**
     * @param array<string, mixed> $values Field code => typed value, in feed order
     * @param string[] $missing Required fields with no value; the item is left out when there are any
     */
    public function __construct(
        public readonly array $values,
        public readonly array $missing = []
    ) {
    }

    /**
     * Whether the item has every required field.
     *
     * @return bool
     */
    public function isListable(): bool
    {
        return $this->missing === [];
    }
}

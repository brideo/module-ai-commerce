<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * What a feed run wrote and what it had to leave out.
 */
class GenerationResult
{
    /**
     * @param int $written Items written to the file
     * @param int $skipped Items left out because a required field had no value
     * @param array<string, int> $missingFields Required field => how many items lacked it
     */
    public function __construct(
        public readonly int $written,
        public readonly int $skipped = 0,
        public readonly array $missingFields = []
    ) {
    }

    /**
     * A sentence about the items left out, empty when none were.
     *
     * @return string
     */
    public function getSkippedSummary(): string
    {
        if ($this->skipped === 0) {
            return '';
        }
        $missingFields = $this->missingFields;
        arsort($missingFields);
        $parts = [];
        foreach ($missingFields as $field => $count) {
            $parts[] = sprintf('%s (%d)', $field, $count);
        }

        return (string) __(
            '%1 item(s) were left out because a required field had no value: %2.',
            $this->skipped,
            implode(', ', $parts)
        );
    }
}

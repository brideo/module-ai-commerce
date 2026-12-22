<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

/**
 * The outcome of a "Map with AI" run: the merged mapping to show in the form, and what was accepted or turned down.
 */
class MappingProposal
{
    /**
     * @param array<int, array<string, string>> $mapping The current mapping with the accepted rows applied
     * @param array<int, array{field: string, source: string, reason: string}> $accepted
     * @param array<int, array{field: string, problem: string}> $rejected
     * @param string $notes The model's notes for the merchant
     */
    public function __construct(
        public readonly array $mapping,
        public readonly array $accepted = [],
        public readonly array $rejected = [],
        public readonly string $notes = ''
    ) {
    }
}

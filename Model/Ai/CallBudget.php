<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

/**
 * Caps how many tool calls one mapping run may make, across all its tools.
 */
class CallBudget
{
    public const DEFAULT_LIMIT = 30;

    private int $used = 0;

    /**
     * @param int $limit
     */
    public function __construct(
        private readonly int $limit = self::DEFAULT_LIMIT
    ) {
    }

    /**
     * Count a call; false when the budget is spent.
     *
     * @return bool
     */
    public function spend(): bool
    {
        if ($this->used >= $this->limit) {
            return false;
        }
        $this->used++;

        return true;
    }
}

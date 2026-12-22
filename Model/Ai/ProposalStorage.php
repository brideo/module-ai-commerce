<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

use Magento\Backend\Model\Session;

/**
 * Holds a suggested mapping in the admin session between the "Map with AI" request and the form that shows it.
 * The form takes it once; it is never saved unless the admin saves the form.
 */
class ProposalStorage
{
    private const KEY_PREFIX = 'upturnstudio_aicommerce_ai_mapping_';

    /**
     * @param Session $session
     */
    public function __construct(
        private readonly Session $session
    ) {
    }

    /**
     * Keep a suggested mapping for the feed's next form load.
     *
     * @param int $feedId
     * @param array<int, array<string, string>> $mapping
     * @return void
     */
    public function put(int $feedId, array $mapping): void
    {
        $this->session->setData(self::KEY_PREFIX . $feedId, $mapping);
    }

    /**
     * The suggested mapping for the feed, removed from the session; null when there is none.
     *
     * @param int $feedId
     * @return array<int, array<string, string>>|null
     */
    public function take(int $feedId): ?array
    {
        $mapping = $this->session->getData(self::KEY_PREFIX . $feedId, true);

        return is_array($mapping) ? $mapping : null;
    }
}

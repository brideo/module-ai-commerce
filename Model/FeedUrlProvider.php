<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Builds the public HTTPS URL OpenAI fetches a feed from when it is set up as a hosted URL.
 */
class FeedUrlProvider
{
    /**
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Public URL of the generated file.
     *
     * @param Feed $feed
     * @return string
     */
    public function getUrl(Feed $feed): string
    {
        $store = $this->storeManager->getStore($feed->getStoreId());

        return $store->getBaseUrl(UrlInterface::URL_TYPE_MEDIA) . $feed->getRelativePath();
    }
}

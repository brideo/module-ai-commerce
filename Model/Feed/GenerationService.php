<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\FeedRepository;
use UpturnStudio\AiCommerce\Model\ResourceModel\Feed as FeedResource;

/**
 * Runs a feed generation and records its outcome on the feed.
 */
class GenerationService
{
    private const LOCK_PREFIX = 'upturnstudio_aicommerce_';

    /**
     * @param FeedRepository $feedRepository
     * @param FeedResource $feedResource
     * @param Generator $generator
     * @param LockManagerInterface $lockManager
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly FeedRepository $feedRepository,
        private readonly FeedResource $feedResource,
        private readonly Generator $generator,
        private readonly LockManagerInterface $lockManager,
        private readonly DateTime $dateTime,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Generate a feed now.
     *
     * @param int $feedId
     * @return GenerationResult
     * @throws LocalizedException When the feed does not exist, is already running, or generation fails
     */
    public function run(int $feedId): GenerationResult
    {
        $feed = $this->feedRepository->getById($feedId);
        $lockName = self::LOCK_PREFIX . $feedId;
        if (!$this->lockManager->lock($lockName, 0)) {
            throw new LocalizedException(__('Feed "%1" is already being generated.', $feed->getName()));
        }

        try {
            $this->feedResource->updateRunState($feedId, ['last_status' => Feed::STATUS_RUNNING]);
            $result = $this->generator->generate($feed);
            $this->feedResource->updateRunState($feedId, [
                'last_status' => Feed::STATUS_SUCCESS,
                'last_message' => $result->getSkippedSummary() ?: null,
                'product_count' => $result->written,
                'skipped_count' => $result->skipped,
                'last_generated_at' => $this->dateTime->gmtDate(),
            ]);

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error(
                'UpturnStudio_AiCommerce: feed ' . $feedId . ' failed - ' . $e->getMessage(),
                ['exception' => $e]
            );
            $this->feedResource->updateRunState($feedId, [
                'last_status' => Feed::STATUS_ERROR,
                'last_message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            throw new LocalizedException(__('Feed "%1" failed: %2', $feed->getName(), $e->getMessage()), $e);
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\AiCommerce\Model\Ai\Tool\GetStoreContextToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\ListCategoryAttributesToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\ListProductAttributesToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\SampleAttributeValuesToolFactory;
use UpturnStudio\AiCommerce\Model\Feed\FieldPool;
use UpturnStudio\AiCommerce\Model\Feed\ValueResolver;
use UpturnStudio\AiCommerce\Model\FeedRepository;
use UpturnStudio\AiCommerce\Model\Management\FeedInputNormalizer;
use UpturnStudio\AiCommerce\Model\Management\FeedValidator;

/**
 * Runs "Map with AI" for a feed and checks every suggested row before anyone sees it.
 *
 * Nothing is saved here. The model can only read catalogue metadata through its tools, every row it returns passes
 * the same validation as a row typed into the form, and it may not type values for business facts.
 */
class MappingAssistant
{
    private const LOCK_PREFIX = 'upturnstudio_aicommerce_ai_';
    private const REASON_LENGTH = 300;

    /**
     * @param FeedRepository $feedRepository
     * @param FieldPool $fieldPool
     * @param FeedInputNormalizer $normalizer
     * @param FeedValidator $validator
     * @param PromptBuilder $promptBuilder
     * @param CatalogInspector $inspector
     * @param ListProductAttributesToolFactory $listProductAttributesFactory
     * @param ListCategoryAttributesToolFactory $listCategoryAttributesFactory
     * @param SampleAttributeValuesToolFactory $sampleValuesFactory
     * @param GetStoreContextToolFactory $storeContextFactory
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly FeedRepository $feedRepository,
        private readonly FieldPool $fieldPool,
        private readonly FeedInputNormalizer $normalizer,
        private readonly FeedValidator $validator,
        private readonly PromptBuilder $promptBuilder,
        private readonly CatalogInspector $inspector,
        private readonly ListProductAttributesToolFactory $listProductAttributesFactory,
        private readonly ListCategoryAttributesToolFactory $listCategoryAttributesFactory,
        private readonly SampleAttributeValuesToolFactory $sampleValuesFactory,
        private readonly GetStoreContextToolFactory $storeContextFactory,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Ask the model for a mapping and merge the rows that pass validation into the feed's current mapping.
     *
     * @param int $feedId
     * @return MappingProposal
     * @throws NoSuchEntityException When the feed does not exist
     * @throws LocalizedException When a run is already going or the AI provider fails
     */
    public function propose(int $feedId): MappingProposal
    {
        $feed = $this->feedRepository->getById($feedId);
        $lockName = self::LOCK_PREFIX . $feedId;
        if (!$this->lockManager->lock($lockName, 0)) {
            throw new LocalizedException(__('AI mapping is already running for this feed. Try again in a minute.'));
        }

        try {
            $current = $feed->getMapping();
            $agent = new FeedMappingAgent($this->createTools($feed->getStoreId()), array_keys($this->fieldPool->getAll()));
            try {
                $response = $agent->prompt($this->promptBuilder->build($current));
            } catch (\Throwable $e) {
                $this->logger->error('UpturnStudio_AiCommerce: AI mapping failed', ['feed' => $feedId, 'exception' => $e]);

                throw new LocalizedException(__('The AI provider could not suggest a mapping: %1', $e->getMessage()), $e);
            }
            $this->logger->info('UpturnStudio_AiCommerce: AI mapping suggested', [
                'feed' => $feedId,
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
            ]);

            return $this->review($current, (array) ($response->structured ?? []));
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }

    /**
     * Check each suggested row and merge the good ones into the current mapping.
     *
     * @param array<int, array<string, mixed>> $current
     * @param array<string, mixed> $answer The model's structured output
     * @return MappingProposal
     */
    public function review(array $current, array $answer): MappingProposal
    {
        $accepted = [];
        $rejected = [];
        $merged = $this->normalizer->normalizeMappingRows($current);
        foreach ((array) ($answer['rows'] ?? []) as $suggestion) {
            if (!is_array($suggestion)) {
                continue;
            }
            $row = $this->normalizer->normalizeMappingRows([$suggestion])[0] ?? null;
            if ($row === null) {
                continue;
            }
            $problem = $this->findProblem($row);
            if ($problem !== null) {
                $rejected[] = ['field' => $row['field'], 'problem' => $problem];
                continue;
            }
            $position = array_search($row['field'], array_column($merged, 'field'), true);
            if ($position === false) {
                $merged[] = $row;
            } else {
                $merged[$position] = $row;
            }
            $accepted[] = [
                'field' => $row['field'],
                'source' => $row['source'],
                'reason' => mb_substr(trim((string) ($suggestion['reason'] ?? '')), 0, self::REASON_LENGTH),
            ];
        }

        return new MappingProposal(
            $this->sortByField($merged),
            $accepted,
            $rejected,
            mb_substr(trim((string) ($answer['notes'] ?? '')), 0, 1000)
        );
    }

    /**
     * Why a suggested row cannot be used, or null when it can.
     *
     * @param array<string, string> $row
     * @return string|null
     */
    private function findProblem(array $row): ?string
    {
        [$type] = ValueResolver::parseSource($row['source']);
        if ($type === ValueResolver::SOURCE_STATIC && !$this->fieldPool->allowsAiStatic($row['field'])) {
            return 'AI may not type a value for this field; set it yourself if it applies.';
        }

        return $this->validator->validateRow($row);
    }

    /**
     * Rows in the order the fields are declared.
     *
     * @param array<int, array<string, string>> $rows
     * @return array<int, array<string, string>>
     */
    private function sortByField(array $rows): array
    {
        $order = array_flip(array_keys($this->fieldPool->getAll()));
        usort($rows, static fn (array $a, array $b): int
            => ($order[$a['field']] ?? PHP_INT_MAX) <=> ($order[$b['field']] ?? PHP_INT_MAX));

        return $rows;
    }

    /**
     * Read-only tools bound to the feed's store view, sharing one call budget.
     *
     * @param int $storeId
     * @return array<int, object>
     */
    private function createTools(int $storeId): array
    {
        $arguments = ['inspector' => $this->inspector, 'budget' => new CallBudget(), 'storeId' => $storeId];

        return [
            $this->listProductAttributesFactory->create($arguments),
            $this->listCategoryAttributesFactory->create($arguments),
            $this->sampleValuesFactory->create($arguments),
            $this->storeContextFactory->create($arguments),
        ];
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Controller\Adminhtml\Feed;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use UpturnStudio\AiCommerce\Model\Ai\MappingAssistant;
use UpturnStudio\AiCommerce\Model\Ai\MappingProposal;
use UpturnStudio\AiCommerce\Model\Ai\ProposalStorage;

/**
 * Asks the AI provider for a field mapping and puts it in the form for review. Nothing is saved.
 */
class AiMap extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'UpturnStudio_AiCommerce::ai_mapping';

    /**
     * @param Context $context
     * @param MappingAssistant $assistant
     * @param ProposalStorage $proposalStorage
     */
    public function __construct(
        Context $context,
        private readonly MappingAssistant $assistant,
        private readonly ProposalStorage $proposalStorage
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $feedId = (int) $this->getRequest()->getParam('feed_id');
        $redirect = $this->resultRedirectFactory->create();
        if (!$feedId) {
            return $redirect->setPath('*/*/');
        }

        try {
            $proposal = $this->assistant->propose($feedId);
            $this->proposalStorage->put($feedId, $proposal->mapping);
            $this->reportProposal($proposal);
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
        }

        return $redirect->setPath('*/*/edit', ['feed_id' => $feedId]);
    }

    /**
     * Tell the admin what changed. Model text is escaped when the messages are rendered.
     *
     * @param MappingProposal $proposal
     * @return void
     */
    private function reportProposal(MappingProposal $proposal): void
    {
        if (!$proposal->accepted) {
            $this->messageManager->addNoticeMessage(__('The AI did not suggest any changes to this mapping.'));
        } else {
            $lines = array_map(fn (array $row): string => sprintf(
                '%s ← %s: %s',
                $row['field'],
                $row['source'],
                $row['reason']
            ), $proposal->accepted);
            $this->messageManager->addComplexSuccessMessage('upturnstudioAiCommerceList', [
                'title' => (string) __(
                    'The AI suggested %1 mapping row(s), shown below. Nothing is saved until you click Save.',
                    count($proposal->accepted)
                ),
                'lines' => $lines,
            ]);
        }
        if ($proposal->rejected) {
            $this->messageManager->addComplexWarningMessage('upturnstudioAiCommerceList', [
                'title' => (string) __('These suggestions were turned down:'),
                'lines' => array_map(
                    static fn (array $row): string => $row['field'] . ': ' . $row['problem'],
                    $proposal->rejected
                ),
            ]);
        }
        if ($proposal->notes !== '') {
            $this->messageManager->addNoticeMessage(__('AI notes: %1', $proposal->notes));
        }
    }
}

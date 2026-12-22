<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Console\Command;

use Magento\Framework\Exception\NoSuchEntityException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use UpturnStudio\AiCommerce\Model\Management\ItemPreviewService;

/**
 * Print the feed item a SKU would produce, without writing the file.
 *
 *   bin/magento upturnstudio:ai-commerce:preview 1 24-MB01
 */
class PreviewCommand extends Command
{
    private const ARGUMENT_FEED_ID = 'feed-id';
    private const ARGUMENT_SKU = 'sku';

    /**
     * @param ItemPreviewService $previewService
     * @param string|null $name
     */
    public function __construct(
        private readonly ItemPreviewService $previewService,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('upturnstudio:ai-commerce:preview');
        $this->setDescription('Show the OpenAI feed item a SKU would produce, and why it would be left out.');
        $this->addArgument(self::ARGUMENT_FEED_ID, InputArgument::REQUIRED, 'Feed ID');
        $this->addArgument(self::ARGUMENT_SKU, InputArgument::REQUIRED, 'Product SKU');

        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $preview = $this->previewService->preview(
                (int) $input->getArgument(self::ARGUMENT_FEED_ID),
                (string) $input->getArgument(self::ARGUMENT_SKU)
            );
        } catch (NoSuchEntityException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        $output->writeln($preview['listed']
            ? '<info>Listed.</info>'
            : '<comment>Left out: ' . $preview['reason'] . '</comment>');
        $output->writeln((string) json_encode(
            (object) $preview['item'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));

        return $preview['listed'] ? Command::SUCCESS : Command::FAILURE;
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai\Tool;

use Stringable;
use UpturnStudio\Ai\Api\ToolInterface;
use UpturnStudio\Ai\Tools\ToolRequest;
use UpturnStudio\AiCommerce\Model\Ai\CallBudget;
use UpturnStudio\AiCommerce\Model\Ai\CatalogInspector;

/**
 * A read-only catalogue tool bound to one store view and one run's call budget. The model cannot choose the store.
 */
abstract class AbstractTool implements ToolInterface
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param CatalogInspector $inspector
     * @param CallBudget $budget
     * @param int $storeId
     */
    public function __construct(
        protected readonly CatalogInspector $inspector,
        private readonly CallBudget $budget,
        protected readonly int $storeId
    ) {
    }

    /**
     * Tool name the model calls.
     *
     * @return string
     */
    abstract public function name(): string;

    /**
     * The tool's answer.
     *
     * @param ToolRequest $request
     * @return mixed Encoded as JSON for the model
     */
    abstract protected function run(ToolRequest $request): mixed;

    /**
     * @inheritdoc
     */
    public function handle(ToolRequest $request): Stringable|string
    {
        if (!$this->budget->spend()) {
            return 'The tool call limit for this run has been reached. Answer with what you have.';
        }
        $request->validate();

        return (string) json_encode($this->run($request), self::JSON_FLAGS);
    }
}

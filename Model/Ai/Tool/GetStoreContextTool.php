<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai\Tool;

use UpturnStudio\Ai\Schema\JsonSchema;
use UpturnStudio\Ai\Tools\ToolRequest;

/**
 * The store's public name, home page, country, currency and weight unit.
 */
class GetStoreContextTool extends AbstractTool
{
    /**
     * @inheritdoc
     */
    public function name(): string
    {
        return 'get_store_context';
    }

    /**
     * @inheritdoc
     */
    public function description(): string
    {
        return 'Get the store\'s public name, home page URL, country, currency and weight unit.';
    }

    /**
     * @inheritdoc
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    protected function run(ToolRequest $request): mixed
    {
        return $this->inspector->getStoreContext($this->storeId);
    }
}

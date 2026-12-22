<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai\Tool;

use UpturnStudio\Ai\Schema\JsonSchema;
use UpturnStudio\Ai\Tools\ToolRequest;

/**
 * Lists category attribute codes and labels.
 */
class ListCategoryAttributesTool extends AbstractTool
{
    /**
     * @inheritdoc
     */
    public function name(): string
    {
        return 'list_category_attributes';
    }

    /**
     * @inheritdoc
     */
    public function description(): string
    {
        return 'List the store\'s category attributes that describe a category\'s content: code and admin label. '
            . 'A "category:<code>" source reads the attribute from the product\'s deepest category.';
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
        return $this->inspector->getCategoryAttributes();
    }
}

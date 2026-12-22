<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai\Tool;

use UpturnStudio\Ai\Schema\JsonSchema;
use UpturnStudio\Ai\Tools\ToolRequest;

/**
 * Lists product attribute codes, labels and input types.
 */
class ListProductAttributesTool extends AbstractTool
{
    /**
     * @inheritdoc
     */
    public function name(): string
    {
        return 'list_product_attributes';
    }

    /**
     * @inheritdoc
     */
    public function description(): string
    {
        return 'List the store\'s product attributes: code, admin label, input type and whether it has a fixed '
            . 'list of options. Values are not included; use sample_attribute_values for those.';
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
        return $this->inspector->getProductAttributes();
    }
}

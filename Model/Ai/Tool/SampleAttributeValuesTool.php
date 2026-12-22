<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai\Tool;

use UpturnStudio\Ai\Schema\JsonSchema;
use UpturnStudio\Ai\Tools\ToolRequest;
use UpturnStudio\AiCommerce\Model\Ai\CatalogInspector;

/**
 * Shows a few example values of named attributes, so the model can tell what an attribute holds.
 */
class SampleAttributeValuesTool extends AbstractTool
{
    /**
     * @inheritdoc
     */
    public function name(): string
    {
        return 'sample_attribute_values';
    }

    /**
     * @inheritdoc
     */
    public function description(): string
    {
        return sprintf(
            'Show up to three example values of up to %d product or category attributes, with how many of the '
            . 'sampled products or categories have a value. Values are shortened. The store may withhold some '
            . 'attributes or turn samples off.',
            CatalogInspector::MAX_CODES_PER_CALL
        );
    }

    /**
     * @inheritdoc
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'entity' => $schema->string()->enum([CatalogInspector::ENTITY_PRODUCT, CatalogInspector::ENTITY_CATEGORY])
                ->description('Whose attributes to sample')
                ->required(),
            'codes' => $schema->array()->items($schema->string())
                ->description(sprintf('Attribute codes, at most %d', CatalogInspector::MAX_CODES_PER_CALL))
                ->required(),
        ];
    }

    /**
     * @inheritdoc
     */
    protected function run(ToolRequest $request): mixed
    {
        $codes = array_values(array_filter((array) $request->get('codes', []), 'is_string'));

        return $this->inspector->getSamples($request->string('entity'), $codes, $this->storeId);
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Ai;

use UpturnStudio\AiCommerce\Model\Feed\FieldPool;
use UpturnStudio\AiCommerce\Model\Feed\Resolver\ResolverPool;

/**
 * Writes the "Map with AI" prompt: every feed field with the sources it accepts, and the current mapping.
 */
class PromptBuilder
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT;

    /**
     * @param FieldPool $fieldPool
     * @param ResolverPool $resolverPool
     */
    public function __construct(
        private readonly FieldPool $fieldPool,
        private readonly ResolverPool $resolverPool
    ) {
    }

    /**
     * The prompt for one feed.
     *
     * @param array<int, array<string, mixed>> $currentMapping
     * @return string
     */
    public function build(array $currentMapping): string
    {
        $fields = [];
        foreach ($this->fieldPool->getAll() as $code => $field) {
            $entry = [
                'field' => $code,
                'type' => (string) ($field['type'] ?? 'string'),
                'required' => !empty($field['required']),
                'about' => (string) ($field['description'] ?? ''),
                'sources' => $this->describeSources($code),
            ];
            if (!empty($field['options'])) {
                $entry['allowed_values'] = array_values((array) $field['options']);
            }
            $fields[] = $entry;
        }

        $current = array_map(static fn (array $row): array => [
            'field' => (string) ($row['field'] ?? ''),
            'source' => (string) ($row['source'] ?? ''),
            'value' => (string) ($row['value'] ?? ''),
            'fallback' => (string) ($row['fallback'] ?? ''),
            'use_parent' => !empty($row['use_parent']) && $row['use_parent'] !== '0',
        ], $currentMapping);

        return "Suggest the mapping for this store's OpenAI product feed.\n\n"
            . "Feed fields:\n" . json_encode($fields, self::JSON_FLAGS) . "\n\n"
            . "Current mapping:\n" . json_encode($current, self::JSON_FLAGS) . "\n\n"
            . 'Use the tools to look at the store\'s attributes, then return rows only for fields you would add or '
            . 'change.';
    }

    /**
     * The kinds of source the field accepts, in words the model can act on.
     *
     * @param string $code
     * @return string[]
     */
    private function describeSources(string $code): array
    {
        $sources = [];
        foreach ($this->resolverPool->getAll() as $resolverCode => $resolver) {
            if (in_array($code, $resolver->getFields(), true)) {
                $sources[] = sprintf('resolver:%s (%s)', $resolverCode, $resolver->getLabel());
            }
        }
        if ($this->fieldPool->isResolverOnly($code)) {
            return $sources;
        }
        $sources[] = 'attribute:<code>';
        $sources[] = 'category:<code>';
        if ($this->fieldPool->allowsTemplate($code)) {
            $sources[] = 'template';
        }
        if ($this->fieldPool->allowsAiStatic($code)) {
            $sources[] = 'static (typed value allowed)';
        }

        return $sources;
    }
}

<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Writer;

/**
 * JSON Lines: one JSON object per item, with only the fields that have a value.
 */
class JsonlWriter implements WriterInterface
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @inheritdoc
     */
    public function getExtension(): string
    {
        return 'jsonl';
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('JSON Lines (.jsonl)');
    }

    /**
     * @inheritdoc
     */
    public function start(array $columns): string
    {
        return '';
    }

    /**
     * @inheritdoc
     */
    public function writeItem(array $item, array $columns): string
    {
        return json_encode((object) $item, self::FLAGS) . "\n";
    }
}

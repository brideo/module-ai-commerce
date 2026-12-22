<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Writer;

/**
 * CSV with a header row of field codes. Lists are written comma-separated, objects as JSON and booleans as
 * "true" or "false"; a field without a value is an empty cell.
 */
class CsvWriter implements WriterInterface
{
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @inheritdoc
     */
    public function getExtension(): string
    {
        return 'csv';
    }

    /**
     * @inheritdoc
     */
    public function getLabel(): string
    {
        return (string) __('CSV (.csv)');
    }

    /**
     * @inheritdoc
     */
    public function start(array $columns): string
    {
        return $this->line($columns);
    }

    /**
     * @inheritdoc
     */
    public function writeItem(array $item, array $columns): string
    {
        $cells = [];
        foreach ($columns as $column) {
            $cells[] = $this->cell($item[$column] ?? null);
        }

        return $this->line($cells);
    }

    /**
     * Text of one cell.
     *
     * @param mixed $value
     * @return string
     */
    private function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) && array_is_list($value) => implode(',', array_map('strval', $value)),
            is_array($value) => json_encode((object) $value, self::JSON_FLAGS),
            default => (string) $value,
        };
    }

    /**
     * A CSV line: cells with commas, quotes or line breaks are quoted, and quotes inside them doubled.
     *
     * @param string[] $cells
     * @return string
     */
    private function line(array $cells): string
    {
        $encoded = array_map(static function (string $cell): string {
            if (strpbrk($cell, ",\"\r\n") === false) {
                return $cell;
            }

            return '"' . str_replace('"', '""', $cell) . '"';
        }, $cells);

        return implode(',', $encoded) . "\r\n";
    }
}

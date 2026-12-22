<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Fixtures;

use UpturnStudio\AiCommerce\Model\Feed\FieldPool;

/**
 * Builds the FieldPool exactly as etc/di.xml declares it, so tests run against the real field definitions.
 */
class ConfiguredFieldPool
{
    /**
     * @var array<string, array<string, mixed>>|null
     */
    private static ?array $fields = null;

    /**
     * @return FieldPool
     */
    public static function create(): FieldPool
    {
        return new FieldPool(self::definitions());
    }

    /**
     * Field definitions from etc/di.xml.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        if (self::$fields !== null) {
            return self::$fields;
        }
        $xml = simplexml_load_file(dirname(__DIR__, 3) . '/etc/di.xml');
        $nodes = $xml->xpath('//type[@name="UpturnStudio\AiCommerce\Model\Feed\FieldPool"]/arguments/argument/item');

        $fields = [];
        foreach ($nodes as $node) {
            $fields[(string) $node['name']] = self::parse($node);
        }

        return self::$fields = $fields;
    }

    /**
     * @param \SimpleXMLElement $node
     * @return mixed
     */
    private static function parse(\SimpleXMLElement $node): mixed
    {
        $type = (string) $node->attributes('http://www.w3.org/2001/XMLSchema-instance')['type'];

        return match ($type) {
            'array' => (static function () use ($node): array {
                $items = [];
                foreach ($node->item as $child) {
                    $items[(string) $child['name']] = self::parse($child);
                }

                return $items;
            })(),
            'boolean' => (string) $node === 'true',
            'number' => (int) (string) $node,
            default => (string) $node,
        };
    }
}

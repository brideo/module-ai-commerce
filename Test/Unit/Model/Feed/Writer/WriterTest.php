<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Feed\Writer;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use UpturnStudio\AiCommerce\Model\Feed\Writer\CsvWriter;
use UpturnStudio\AiCommerce\Model\Feed\Writer\JsonlWriter;
use UpturnStudio\AiCommerce\Model\Feed\Writer\WriterPool;

class WriterTest extends TestCase
{
    private const COLUMNS = ['item_id', 'title', 'is_eligible_search', 'target_countries', 'variant_dict'];

    private const ITEM = [
        'item_id' => 'SKU-1',
        'title' => 'Trail "Pro" shoes, black',
        'is_eligible_search' => false,
        'target_countries' => ['US', 'CA'],
        'variant_dict' => ['color' => 'Black'],
    ];

    public function testJsonLinesWritesOneObjectPerLine(): void
    {
        $out = $this->capture(new JsonlWriter());

        $this->assertSame(
            '{"item_id":"SKU-1","title":"Trail \"Pro\" shoes, black","is_eligible_search":false,'
            . '"target_countries":["US","CA"],"variant_dict":{"color":"Black"}}' . "\n",
            $out
        );
    }

    public function testCsvWritesAHeaderAndFlattensValues(): void
    {
        $out = $this->capture(new CsvWriter());

        $this->assertSame(
            'item_id,title,is_eligible_search,target_countries,variant_dict' . "\r\n"
            . 'SKU-1,"Trail ""Pro"" shoes, black",false,"US,CA","{""color"":""Black""}"' . "\r\n",
            $out
        );
    }

    public function testAnUnknownFormatIsRefused(): void
    {
        $this->expectException(LocalizedException::class);
        (new WriterPool(['jsonl' => new JsonlWriter()]))->get('xml');
    }

    private function capture(JsonlWriter|CsvWriter $writer): string
    {
        return $writer->start(self::COLUMNS) . $writer->writeItem(self::ITEM, self::COLUMNS);
    }
}

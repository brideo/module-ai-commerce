<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed\Writer;

/**
 * Serialises feed items into one file format, a line at a time so large catalogues stream to disk.
 */
interface WriterInterface
{
    /**
     * File extension, without the dot.
     *
     * @return string
     */
    public function getExtension(): string;

    /**
     * Label shown in the feed form.
     *
     * @return string
     */
    public function getLabel(): string;

    /**
     * Text written before the first item, such as a header row.
     *
     * @param string[] $columns Field codes the feed may write, in order
     * @return string
     */
    public function start(array $columns): string;

    /**
     * One item, including its line ending.
     *
     * @param array<string, mixed> $item Field code => typed value
     * @param string[] $columns Field codes the feed may write, in order
     * @return string
     */
    public function writeItem(array $item, array $columns): string;
}

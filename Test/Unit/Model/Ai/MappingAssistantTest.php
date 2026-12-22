<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Test\Unit\Model\Ai;

use Magento\Catalog\Model\Product;
use Magento\Cron\Model\ScheduleFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use UpturnStudio\Ai\Ai;
use UpturnStudio\AiCommerce\Model\Ai\CatalogInspector;
use UpturnStudio\AiCommerce\Model\Ai\FeedMappingAgent;
use UpturnStudio\AiCommerce\Model\Ai\MappingAssistant;
use UpturnStudio\AiCommerce\Model\Ai\PromptBuilder;
use UpturnStudio\AiCommerce\Model\Ai\Tool\GetStoreContextToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\ListCategoryAttributesToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\ListProductAttributesToolFactory;
use UpturnStudio\AiCommerce\Model\Ai\Tool\SampleAttributeValuesToolFactory;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\Feed\Resolver\ResolverInterface;
use UpturnStudio\AiCommerce\Model\Feed\Resolver\ResolverPool;
use UpturnStudio\AiCommerce\Model\Feed\Writer\WriterPool;
use UpturnStudio\AiCommerce\Model\FeedRepository;
use UpturnStudio\AiCommerce\Model\Management\FeedInputNormalizer;
use UpturnStudio\AiCommerce\Model\Management\FeedValidator;
use UpturnStudio\AiCommerce\Model\Source\ProductType;
use UpturnStudio\AiCommerce\Test\Unit\Fixtures\ConfiguredFieldPool;

class MappingAssistantTest extends TestCase
{
    /**
     * Product attributes that exist in the test catalogue.
     */
    private const PRODUCT_ATTRIBUTES = ['name', 'description', 'manufacturer', 'color', 'gtin'];

    private const CURRENT = [
        ['field' => 'item_id', 'source' => 'attribute:sku', 'value' => '', 'fallback' => '', 'use_parent' => '0'],
        ['field' => 'title', 'source' => 'attribute:name', 'value' => '', 'fallback' => '', 'use_parent' => '0'],
    ];

    /**
     * @var MappingAssistant
     */
    private MappingAssistant $assistant;

    /**
     * @var array<int, object>
     */
    private array $dependencies;

    protected function setUp(): void
    {
        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(function (string $entity, string $code) {
            $known = $entity === Product::ENTITY && in_array($code, [...self::PRODUCT_ATTRIBUTES, 'sku'], true);

            return $this->createConfiguredStub(AbstractAttribute::class, ['getId' => $known ? 1 : null]);
        });

        $priceResolver = $this->createConfiguredStub(ResolverInterface::class, [
            'getLabel' => 'Price',
            'getFields' => ['price'],
        ]);
        $resolverPool = new ResolverPool(['price' => $priceResolver]);
        $fieldPool = ConfiguredFieldPool::create();
        $validator = new FeedValidator(
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(ScheduleFactory::class),
            $fieldPool,
            $resolverPool,
            new WriterPool(),
            $eavConfig,
            $this->createStub(ProductType::class)
        );

        $feed = $this->createConfiguredStub(Feed::class, ['getMapping' => self::CURRENT, 'getStoreId' => 1]);
        $repository = $this->createStub(FeedRepository::class);
        $repository->method('getById')->willReturn($feed);
        $this->dependencies = [
            $repository,
            $fieldPool,
            new FeedInputNormalizer(),
            $validator,
            new PromptBuilder($fieldPool, $resolverPool),
            $this->createStub(CatalogInspector::class),
            $this->createStub(ListProductAttributesToolFactory::class),
            $this->createStub(ListCategoryAttributesToolFactory::class),
            $this->createStub(SampleAttributeValuesToolFactory::class),
            $this->createStub(GetStoreContextToolFactory::class),
        ];
        $this->assistant = $this->createAssistant($this->createStub(LockManagerInterface::class));
    }

    protected function tearDown(): void
    {
        Ai::reset();
    }

    public function testValidSuggestionsAreMergedInFieldOrder(): void
    {
        $proposal = $this->assistant->review(self::CURRENT, ['rows' => [
            $this->row('brand', 'attribute:manufacturer', use_parent: true, reason: 'Manufacturer holds the brand.'),
            $this->row('title', 'template', '{{name}} - {{color}}'),
            $this->row('price', 'resolver:price'),
        ], 'notes' => 'Set a return policy.']);

        $this->assertSame(['item_id', 'title', 'brand', 'price'], array_column($proposal->mapping, 'field'));
        $this->assertSame('{{name}} - {{color}}', $proposal->mapping[1]['value']);
        $this->assertSame('1', $proposal->mapping[2]['use_parent']);
        $this->assertCount(3, $proposal->accepted);
        $this->assertSame('Manufacturer holds the brand.', $proposal->accepted[0]['reason']);
        $this->assertSame([], $proposal->rejected);
        $this->assertSame('Set a return policy.', $proposal->notes);
    }

    public function testTheAiCannotTypeBusinessFacts(): void
    {
        $proposal = $this->assistant->review(self::CURRENT, ['rows' => [
            $this->row('return_policy', 'static', 'https://evil.example/returns'),
            $this->row('accepts_returns', 'static', 'true'),
            $this->row('brand', 'static', 'Northline'),
        ]]);

        $this->assertSame(['brand'], array_column($proposal->accepted, 'field'));
        $this->assertSame(['return_policy', 'accepts_returns'], array_column($proposal->rejected, 'field'));
        $this->assertNotContains('return_policy', array_column($proposal->mapping, 'field'));
    }

    public function testRowsThatWouldFailTheFormAreTurnedDown(): void
    {
        $proposal = $this->assistant->review(self::CURRENT, ['rows' => [
            $this->row('not_a_field', 'attribute:name'),
            $this->row('color', 'attribute:password_hash'),
            $this->row('material', 'category:secret'),
            $this->row('title', 'template', '{{unknown_code}}'),
            $this->row('price', 'template', '{{price}}'),
            $this->row('variant_dict', 'attribute:color'),
            $this->row('gtin', 'resolver:price'),
            $this->row('description', 'attribute:description', fallback: str_repeat('x', 6000)),
            'not a row',
        ]]);

        $this->assertSame([], $proposal->accepted);
        $this->assertCount(8, $proposal->rejected);
        $this->assertSame(self::CURRENT, $proposal->mapping);
    }

    public function testSuggestionsAreRunThroughTheFormNormalizer(): void
    {
        $proposal = $this->assistant->review([], ['rows' => [
            ['field' => ' color ', 'source' => 'attribute:color', 'use_parent' => 'yes', 'extra' => 'dropped'],
        ]]);

        $this->assertSame(
            [['field' => 'color', 'source' => 'attribute:color', 'value' => '', 'fallback' => '', 'use_parent' => '1']],
            $proposal->mapping
        );
    }

    public function testProposeAsksTheAgentAndNeverSaves(): void
    {
        FeedMappingAgent::fake([[
            'rows' => [$this->row('gtin', 'attribute:gtin'), $this->row('seller_tos', 'static', 'https://x.test')],
            'notes' => '',
        ]]);
        $lockManager = $this->createMock(LockManagerInterface::class);
        $lockManager->expects($this->once())->method('lock')->willReturn(true);
        $lockManager->expects($this->once())->method('unlock');

        $proposal = $this->createAssistant($lockManager)->propose(5);

        $this->assertSame(['item_id', 'title', 'gtin'], array_column($proposal->mapping, 'field'));
        $this->assertSame(['seller_tos'], array_column($proposal->rejected, 'field'));
        FeedMappingAgent::assertPrompted(static fn ($prompt): bool => str_contains($prompt->prompt, '"field": "gtin"'));
    }

    public function testOnlyOneRunPerFeedAtATime(): void
    {
        FeedMappingAgent::fake([['rows' => [], 'notes' => '']]);
        $lockManager = $this->createStub(LockManagerInterface::class);
        $lockManager->method('lock')->willReturn(false);

        $this->expectException(LocalizedException::class);
        $this->createAssistant($lockManager)->propose(5);
    }

    private function createAssistant(LockManagerInterface $lockManager): MappingAssistant
    {
        $logger = $this->createStub(LoggerInterface::class);

        return new MappingAssistant(...[...$this->dependencies, $lockManager, $logger]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        string $field,
        string $source,
        string $value = '',
        string $fallback = '',
        bool $use_parent = false,
        string $reason = 'Because.'
    ): array {
        return compact('field', 'source', 'value', 'fallback', 'use_parent', 'reason');
    }
}

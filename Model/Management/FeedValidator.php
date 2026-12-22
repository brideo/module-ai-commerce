<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Management;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Cron\Model\ScheduleFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\AiCommerce\Model\Feed;
use UpturnStudio\AiCommerce\Model\Feed\FieldPool;
use UpturnStudio\AiCommerce\Model\Feed\Resolver\ResolverPool;
use UpturnStudio\AiCommerce\Model\Feed\ValueResolver;
use UpturnStudio\AiCommerce\Model\Feed\Writer\WriterPool;
use UpturnStudio\AiCommerce\Model\Source\ProductType;

/**
 * Checks a complete feed definition and reports every problem at once.
 */
class FeedValidator
{
    private const NAME_LIMIT = 255;
    private const VALUE_LIMIT = 5000;

    private const VISIBILITIES = [
        Visibility::VISIBILITY_IN_CATALOG,
        Visibility::VISIBILITY_IN_SEARCH,
        Visibility::VISIBILITY_BOTH,
    ];

    /**
     * @param StoreManagerInterface $storeManager
     * @param ScheduleFactory $scheduleFactory
     * @param FieldPool $fieldPool
     * @param ResolverPool $resolverPool
     * @param WriterPool $writerPool
     * @param EavConfig $eavConfig
     * @param ProductType $productTypeSource
     */
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScheduleFactory $scheduleFactory,
        private readonly FieldPool $fieldPool,
        private readonly ResolverPool $resolverPool,
        private readonly WriterPool $writerPool,
        private readonly EavConfig $eavConfig,
        private readonly ProductType $productTypeSource
    ) {
    }

    /**
     * Problems with a complete, normalised feed definition; empty when it is valid.
     *
     * @param array<string, mixed> $feed
     * @return string[]
     */
    public function validate(array $feed): array
    {
        $errors = [];

        $name = (string) ($feed['name'] ?? '');
        if ($name === '') {
            $errors[] = 'A feed name is required.';
        } elseif (mb_strlen($name) > self::NAME_LIMIT) {
            $errors[] = sprintf('The feed name is limited to %d characters.', self::NAME_LIMIT);
        }

        if (!$this->storeExists((int) ($feed['store_id'] ?? 0))) {
            $errors[] = sprintf('store_id %d is not a store view.', (int) ($feed['store_id'] ?? 0));
        }

        if (!$this->writerPool->has((string) ($feed['format'] ?? ''))) {
            $errors[] = sprintf(
                'format must be one of: %s.',
                implode(', ', array_keys($this->writerPool->getAll()))
            );
        }

        if (!in_array($feed['price_tax'] ?? '', [
            Feed::PRICE_TAX_AUTO,
            Feed::PRICE_TAX_INCLUDING,
            Feed::PRICE_TAX_EXCLUDING,
        ], true)) {
            $errors[] = 'price_tax must be auto, incl or excl.';
        }

        $cron = $feed['cron_expression'] ?? null;
        if ($cron !== null && !$this->isValidCron((string) $cron)) {
            $errors[] = sprintf('"%s" is not a valid cron expression.', $cron);
        }

        array_push($errors, ...$this->validateFilters((array) ($feed['filters'] ?? [])));
        array_push($errors, ...$this->validateMapping((array) ($feed['mapping'] ?? [])));

        return $errors;
    }

    /**
     * Problems with mapping rows; empty when they are valid.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return string[]
     */
    public function validateMapping(array $rows): array
    {
        $errors = [];
        foreach ($rows as $index => $row) {
            $code = (string) ($row['field'] ?? '');
            $error = $this->validateRow($row);
            if ($error !== null) {
                $errors[] = sprintf('Mapping row %d (%s): %s', $index + 1, $code === '' ? 'no field' : $code, $error);
            }
        }

        return $errors;
    }

    /**
     * The problem with one mapping row, null when it is valid.
     *
     * @param array<string, mixed> $row
     * @return string|null
     */
    public function validateRow(array $row): ?string
    {
        $field = (string) ($row['field'] ?? '');
        if (!$this->fieldPool->has($field)) {
            return sprintf('"%s" is not an OpenAI feed field.', $field);
        }
        $value = (string) ($row['value'] ?? '');
        if (mb_strlen($value) > self::VALUE_LIMIT || mb_strlen((string) ($row['fallback'] ?? '')) > self::VALUE_LIMIT) {
            return sprintf('values are limited to %d characters.', self::VALUE_LIMIT);
        }
        if ($this->fieldPool->isResolverOnly($field) && !str_starts_with((string) ($row['source'] ?? ''), 'resolver:')) {
            return sprintf('only a built-in source can fill %s. Use one of: %s.', $field, $this->resolverCodes($field));
        }

        return $this->validateSource($field, (string) ($row['source'] ?? ''), $value);
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    private function validateFilters(array $filters): array
    {
        $errors = [];
        $knownTypes = array_column($this->productTypeSource->toOptionArray(), 'value');
        foreach ((array) ($filters['product_types'] ?? []) as $type) {
            if (!in_array($type, $knownTypes, true)) {
                $errors[] = sprintf(
                    'Product type "%s" cannot be listed. Use one of: %s. Configurable products are always listed '
                    . 'through their variants.',
                    $type,
                    implode(', ', $knownTypes)
                );
            }
        }
        foreach ((array) ($filters['visibility'] ?? []) as $visibility) {
            if (!in_array((int) $visibility, self::VISIBILITIES, true)) {
                $errors[] = sprintf('Visibility %d is not valid. Use 2 (catalog), 3 (search) or 4 (both).', $visibility);
            }
        }

        return $errors;
    }

    /**
     * @param string $field
     * @param string $source
     * @param string $value
     * @return string|null
     */
    private function validateSource(string $field, string $source, string $value): ?string
    {
        if ($source === '') {
            return 'source is required.';
        }
        [$type, $code] = ValueResolver::parseSource($source);

        return match ($type) {
            ValueResolver::SOURCE_STATIC => $this->validateStatic($field, $value),
            ValueResolver::SOURCE_TEMPLATE => $this->validateTemplate($field, $value),
            ValueResolver::SOURCE_RESOLVER => $this->validateResolver($field, $code),
            ValueResolver::SOURCE_ATTRIBUTE => $this->validateAttribute(Product::ENTITY, $code, 'product'),
            ValueResolver::SOURCE_CATEGORY => $this->validateAttribute(Category::ENTITY, $code, 'category'),
            default => sprintf(
                'source "%s" is not valid. Use static, template, attribute:<code>, category:<code> or resolver:<code>.',
                $source
            ),
        };
    }

    /**
     * @param string $field
     * @param string $value
     * @return string|null
     */
    private function validateStatic(string $field, string $value): ?string
    {
        if (!$this->fieldPool->allowsStatic($field)) {
            return sprintf('%s is different for every item, so it cannot be one typed value.', $field);
        }

        return trim($value) === '' ? 'a static source needs a value.' : null;
    }

    /**
     * @param string $field
     * @param string $value
     * @return string|null
     */
    private function validateTemplate(string $field, string $value): ?string
    {
        if (!$this->fieldPool->allowsTemplate($field)) {
            return sprintf('%s cannot be a template; templates are for text and URL fields.', $field);
        }
        $tokens = ValueResolver::getTemplateTokens($value);
        if (!$tokens) {
            return 'a template needs at least one {{attribute_code}} token.';
        }
        foreach ($tokens as $token) {
            if (!$this->attributeExists(Product::ENTITY, $token)) {
                return sprintf('the template uses {{%s}}, which is not a product attribute.', $token);
            }
        }

        return null;
    }

    /**
     * @param string $field
     * @param string $code
     * @return string|null
     */
    private function validateResolver(string $field, string $code): ?string
    {
        $resolver = $this->resolverPool->get($code);
        if ($resolver === null || !in_array($field, $resolver->getFields(), true)) {
            $allowed = $this->resolverCodes($field);

            return $allowed === ''
                ? sprintf('no built-in source fills %s.', $field)
                : sprintf('"resolver:%s" cannot fill %s. Use one of: %s.', $code, $field, $allowed);
        }

        return null;
    }

    /**
     * @param string $entityType
     * @param string $code
     * @param string $entityLabel
     * @return string|null
     */
    private function validateAttribute(string $entityType, string $code, string $entityLabel): ?string
    {
        return $this->attributeExists($entityType, $code)
            ? null
            : sprintf('"%s" is not a %s attribute.', $code, $entityLabel);
    }

    /**
     * Built-in sources that can fill a field, as "resolver:<code>" text.
     *
     * @param string $field
     * @return string
     */
    private function resolverCodes(string $field): string
    {
        $codes = [];
        foreach ($this->resolverPool->getAll() as $code => $resolver) {
            if (in_array($field, $resolver->getFields(), true)) {
                $codes[] = 'resolver:' . $code;
            }
        }

        return implode(', ', $codes);
    }

    /**
     * @param string $entityType
     * @param string $code
     * @return bool
     */
    private function attributeExists(string $entityType, string $code): bool
    {
        return $code !== '' && (bool) $this->eavConfig->getAttribute($entityType, $code)->getId();
    }

    /**
     * @param int $storeId
     * @return bool
     */
    private function storeExists(int $storeId): bool
    {
        if ($storeId <= 0) {
            return false;
        }
        try {
            $this->storeManager->getStore($storeId);

            return true;
        } catch (NoSuchEntityException $e) {
            return false;
        }
    }

    /**
     * @param string $expression
     * @return bool
     */
    private function isValidCron(string $expression): bool
    {
        try {
            $this->scheduleFactory->create()->setCronExpr($expression)->setScheduledAt(time())->trySchedule();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

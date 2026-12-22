<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * The OpenAI product feed fields offered in the mapping editor, in the order they are written.
 *
 * Populated through di.xml, so other modules can add fields without code changes. Each definition has a label,
 * a type (see FieldType) and flags saying whether it is required and which sources may fill it.
 */
class FieldPool
{
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/';

    /**
     * @param array<string, array<string, mixed>> $fields
     */
    public function __construct(
        private readonly array $fields = []
    ) {
    }

    /**
     * Field definitions keyed by field code.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getAll(): array
    {
        return $this->fields;
    }

    /**
     * One field definition, null when the code is not a field.
     *
     * @param string $code
     * @return array<string, mixed>|null
     */
    public function get(string $code): ?array
    {
        return $this->fields[$code] ?? null;
    }

    /**
     * Whether the code is one of the configured fields.
     *
     * @param string $code
     * @return bool
     */
    public function has(string $code): bool
    {
        return isset($this->fields[$code]);
    }

    /**
     * Codes of the fields every item must have.
     *
     * @return string[]
     */
    public function getRequiredCodes(): array
    {
        return array_keys(array_filter($this->fields, static fn (array $field): bool => !empty($field['required'])));
    }

    /**
     * Value type of a field.
     *
     * @param string $code
     * @return string
     */
    public function getType(string $code): string
    {
        return (string) ($this->fields[$code]['type'] ?? FieldType::STRING);
    }

    /**
     * Whether an admin may type one value for every item.
     *
     * @param string $code
     * @return bool
     */
    public function allowsStatic(string $code): bool
    {
        return !empty($this->fields[$code]['allow_static']);
    }

    /**
     * Whether "Map with AI" may suggest a typed value. Business facts such as return policies are left to people.
     *
     * @param string $code
     * @return bool
     */
    public function allowsAiStatic(string $code): bool
    {
        return $this->allowsStatic($code) && !empty($this->fields[$code]['ai_static']);
    }

    /**
     * Whether a template of attribute tokens may fill the field.
     *
     * @param string $code
     * @return bool
     */
    public function allowsTemplate(string $code): bool
    {
        return !$this->isResolverOnly($code) && in_array($this->getType($code), FieldType::TEMPLATE_TYPES, true);
    }

    /**
     * Whether only a built-in source can fill the field.
     *
     * @param string $code
     * @return bool
     */
    public function isResolverOnly(string $code): bool
    {
        return !empty($this->fields[$code]['resolver_only']);
    }

    /**
     * Whether the code is well formed enough to be written as a feed key.
     *
     * @param string $code
     * @return bool
     */
    public function isValidCode(string $code): bool
    {
        return (bool) preg_match(self::CODE_PATTERN, $code);
    }
}

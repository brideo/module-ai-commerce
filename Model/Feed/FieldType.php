<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * Value types of OpenAI feed fields. Each one decides how a mapped value is checked and written.
 */
class FieldType
{
    public const STRING = 'string';
    public const TEXT = 'text';
    public const URL = 'url';
    public const URL_LIST = 'url_list';
    public const MONEY = 'money';
    public const BOOLEAN = 'boolean';
    public const INTEGER = 'integer';
    public const DECIMAL = 'decimal';
    public const RATING = 'rating';
    public const ENUM = 'enum';
    public const GTIN = 'gtin';
    public const COUNTRY = 'country';
    public const COUNTRY_LIST = 'country_list';
    public const STRING_MAP = 'string_map';
    public const SHIPPING = 'shipping';
    public const DIMENSIONS = 'dimensions';

    /**
     * Types whose value can be written as a template of attribute tokens.
     */
    public const TEMPLATE_TYPES = [self::STRING, self::TEXT, self::URL];
}

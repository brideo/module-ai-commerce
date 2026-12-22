<?php
/**
 * UpturnStudio_AiCommerce
 */
declare(strict_types=1);

namespace UpturnStudio\AiCommerce\Model\Feed;

/**
 * Turns the raw text a mapping row produced into the typed value the OpenAI feed expects for that field.
 *
 * A value that cannot be read as the field's type is left out (null) rather than sent malformed, as the schema
 * asks: "omit an unknown value" and never use placeholders.
 */
class FieldFormatter
{
    /**
     * Currencies written without minor units.
     */
    private const ZERO_DECIMAL_CURRENCIES = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF',
        'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    private const MAX_URLS = 20;

    /**
     * Common ways shops write enum values, keyed by the normalised text.
     */
    private const ENUM_ALIASES = [
        'instock' => 'in_stock', 'available' => 'in_stock', 'yes' => 'in_stock',
        'outofstock' => 'out_of_stock', 'sold_out' => 'out_of_stock', 'soldout' => 'out_of_stock',
        'unavailable' => 'out_of_stock',
        'preorder' => 'pre_order', 'pre_order' => 'pre_order',
        'back_order' => 'backorder', 'backordered' => 'backorder', 'on_backorder' => 'backorder',
        'men' => 'male', 'man' => 'male', 'mens' => 'male', 'men_s' => 'male', 'm' => 'male', 'boys' => 'male',
        'women' => 'female', 'woman' => 'female', 'womens' => 'female', 'women_s' => 'female', 'ladies' => 'female',
        'f' => 'female', 'girls' => 'female',
        'all' => 'unisex', 'both' => 'unisex',
        'baby' => 'infant', 'babies' => 'infant', 'kid' => 'kids', 'child' => 'kids', 'children' => 'kids',
        'adults' => 'adult', 'grown_up' => 'adult',
        'brand_new' => 'new', 'used_like_new' => 'used', 'second_hand' => 'used', 'pre_owned' => 'used',
        'preowned' => 'used', 'refurb' => 'refurbished', 'reconditioned' => 'refurbished',
        'renewed' => 'refurbished',
        'inch' => 'in', 'inches' => 'in', 'centimeter' => 'cm', 'centimeters' => 'cm', 'centimetre' => 'cm',
        'centimetres' => 'cm', 'foot' => 'ft', 'feet' => 'ft', 'meter' => 'm', 'meters' => 'm', 'metre' => 'm',
        'metres' => 'm', 'millimeter' => 'mm', 'millimeters' => 'mm', 'millimetre' => 'mm', 'millimetres' => 'mm',
        'gram' => 'g', 'grams' => 'g', 'kilogram' => 'kg', 'kilograms' => 'kg', 'kgs' => 'kg', 'kilo' => 'kg',
        'ounce' => 'oz', 'ounces' => 'oz', 'pound' => 'lb', 'pounds' => 'lb', 'lbs' => 'lb',
    ];

    /**
     * @param FieldPool $fieldPool
     * @param ValueSanitizer $sanitizer
     */
    public function __construct(
        private readonly FieldPool $fieldPool,
        private readonly ValueSanitizer $sanitizer
    ) {
    }

    /**
     * The field's value, or null when nothing usable was mapped.
     *
     * @param string $code Field code
     * @param array<int|string, string> $values A list of strings, or a key => value map for map fields
     * @param string $currencyCode Store currency, added to plain-number money values
     * @return string|int|bool|array<int|string, string>|null
     */
    public function format(string $code, array $values, string $currencyCode): string|int|bool|array|null
    {
        $field = $this->fieldPool->get($code) ?? [];
        $first = $this->first($values);

        $value = match ((string) ($field['type'] ?? FieldType::STRING)) {
            FieldType::STRING, FieldType::TEXT => $this->formatText($first, $field),
            FieldType::URL => $this->formatUrl($first),
            FieldType::URL_LIST => $this->formatUrlList($values),
            FieldType::MONEY => $this->formatMoney($first, $currencyCode, !empty($field['allow_zero'])),
            FieldType::BOOLEAN => $this->formatBoolean($first),
            FieldType::INTEGER => $this->formatInteger($first, !empty($field['positive'])),
            FieldType::DECIMAL => $this->formatDecimal($first),
            FieldType::RATING => $this->formatRating($first),
            FieldType::ENUM => $this->formatEnum($first, array_values((array) ($field['options'] ?? []))),
            FieldType::GTIN => $this->formatGtin($first),
            FieldType::COUNTRY => $this->formatCountry($first),
            FieldType::COUNTRY_LIST => $this->formatCountryList($values),
            FieldType::STRING_MAP => $this->formatMap($values),
            FieldType::SHIPPING => $this->formatShipping($first),
            default => null,
        };

        if ($value === null && isset($field['empty_value'])) {
            return (string) $field['empty_value'];
        }

        return $value;
    }

    /**
     * Whether a GTIN has a valid length and check digit.
     *
     * @param string $gtin Digits only
     * @return bool
     */
    public function isValidGtin(string $gtin): bool
    {
        if (!preg_match('/^\d+$/', $gtin) || !in_array(strlen($gtin), [8, 12, 13, 14], true)) {
            return false;
        }
        $digits = array_map('intval', str_split($gtin));
        $check = array_pop($digits);
        $sum = 0;
        // From the rightmost digit before the check digit, weights alternate 3, 1, 3, ...
        foreach (array_reverse($digits) as $position => $digit) {
            $sum += $digit * ($position % 2 === 0 ? 3 : 1);
        }

        return (10 - ($sum % 10)) % 10 === $check;
    }

    /**
     * @param array<int|string, mixed> $values
     * @return string
     */
    private function first(array $values): string
    {
        $value = reset($values);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * @param string $value
     * @param array<string, mixed> $field
     * @return string|null
     */
    private function formatText(string $value, array $field): ?string
    {
        $maxLength = isset($field['max_length']) ? (int) $field['max_length'] : null;
        $clean = $this->sanitizer->clean($value, $maxLength ?: null);

        return $clean === '' ? null : $clean;
    }

    /**
     * @param string $value
     * @return string|null
     */
    private function formatUrl(string $value): ?string
    {
        $value = str_replace(' ', '%20', trim($value));
        if (!preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $value)) {
            return null;
        }

        return parse_url($value, PHP_URL_HOST) ? $value : null;
    }

    /**
     * @param array<int|string, string> $values
     * @return string[]|null
     */
    private function formatUrlList(array $values): ?array
    {
        $urls = [];
        foreach ($values as $value) {
            foreach (explode(',', (string) $value) as $part) {
                $url = $this->formatUrl($part);
                if ($url !== null && !in_array($url, $urls, true)) {
                    $urls[] = $url;
                }
            }
        }

        return $urls ? array_slice($urls, 0, self::MAX_URLS) : null;
    }

    /**
     * Money as "amount CUR", e.g. "79.99 USD".
     *
     * @param string $value
     * @param string $currencyCode
     * @param bool $allowZero
     * @return string|null
     */
    private function formatMoney(string $value, string $currencyCode, bool $allowZero): ?string
    {
        if (!preg_match('/^(\d+(?:\.\d+)?)\s*([A-Za-z]{3})?$/', str_replace(',', '', $value), $matches)) {
            return null;
        }
        $amount = (float) $matches[1];
        $currency = strtoupper($matches[2] ?? '') ?: strtoupper($currencyCode);
        if ($currency === '' || $amount < 0 || ($amount == 0 && !$allowZero)) {
            return null;
        }
        $decimals = in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true) ? 0 : 2;

        return number_format($amount, $decimals, '.', '') . ' ' . $currency;
    }

    /**
     * @param string $value
     * @return bool|null
     */
    private function formatBoolean(string $value): ?bool
    {
        if ($value === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }

    /**
     * @param string $value
     * @param bool $positive
     * @return int|null
     */
    private function formatInteger(string $value, bool $positive): ?int
    {
        if (!preg_match('/^\d+(\.0+)?$/', $value)) {
            return null;
        }
        $number = (int) $value;

        return $positive && $number < 1 ? null : $number;
    }

    /**
     * A positive decimal as plain text, e.g. "0.75".
     *
     * @param string $value
     * @return string|null
     */
    private function formatDecimal(string $value): ?string
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            return null;
        }
        $text = rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');

        return $text === '0' ? null : $text;
    }

    /**
     * A 0-5 rating with two decimals, e.g. "4.50".
     *
     * @param string $value
     * @return string|null
     */
    private function formatRating(string $value): ?string
    {
        if (!is_numeric($value) || (float) $value < 0 || (float) $value > 5) {
            return null;
        }

        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @param string $value
     * @param string[] $options
     * @return string|null
     */
    private function formatEnum(string $value, array $options): ?string
    {
        if ($value === '') {
            return null;
        }
        foreach ($options as $option) {
            if (strcasecmp($option, $value) === 0) {
                return $option;
            }
        }
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($value)), '_');
        $candidate = self::ENUM_ALIASES[$key] ?? $key;

        return in_array($candidate, $options, true) ? $candidate : null;
    }

    /**
     * @param string $value
     * @return string|null
     */
    private function formatGtin(string $value): ?string
    {
        $digits = (string) preg_replace('/[\s-]/', '', $value);

        return $this->isValidGtin($digits) ? $digits : null;
    }

    /**
     * @param string $value
     * @return string|null
     */
    private function formatCountry(string $value): ?string
    {
        $code = strtoupper(trim($value));

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    /**
     * @param array<int|string, string> $values
     * @return string[]|null
     */
    private function formatCountryList(array $values): ?array
    {
        $codes = [];
        foreach ($values as $value) {
            $value = trim((string) $value);
            $decoded = str_starts_with($value, '[') ? json_decode($value, true) : null;
            $parts = is_array($decoded) ? $decoded : (preg_split('/[\s,;|]+/', $value) ?: []);
            foreach ($parts as $part) {
                $code = is_scalar($part) ? $this->formatCountry((string) $part) : null;
                if ($code !== null && !in_array($code, $codes, true)) {
                    $codes[] = $code;
                }
            }
        }

        return $codes ?: null;
    }

    /**
     * An object of strings, from a key => value array, JSON text, or "key=value; key=value" text.
     *
     * @param array<int|string, string> $values
     * @return array<string, string>|null
     */
    private function formatMap(array $values): ?array
    {
        $pairs = array_is_list($values) ? $this->parseMap($this->first($values)) : $values;

        $map = [];
        foreach ($pairs as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }
            $key = $this->sanitizer->clean((string) $key, 100);
            $value = $this->sanitizer->clean((string) $value, 255);
            if ($key !== '' && $value !== '') {
                $map[$key] = $value;
            }
        }

        return $map ?: null;
    }

    /**
     * @param string $value
     * @return array<int|string, mixed>
     */
    private function parseMap(string $value): array
    {
        if ($value === '') {
            return [];
        }
        if (str_starts_with($value, '{')) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }
        $pairs = [];
        foreach (preg_split('/[;\n]+/', $value) ?: [] as $pair) {
            $parts = explode('=', $pair, 2);
            if (count($parts) === 2) {
                $pairs[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $pairs;
    }

    /**
     * A shipping tuple: country:region:service_class:price.
     *
     * @param string $value
     * @return string|null
     */
    private function formatShipping(string $value): ?string
    {
        return preg_match('/^[A-Z]{2}:[^:]*:[^:]+:\d+(\.\d+)? [A-Z]{3}$/', $value) ? $value : null;
    }
}

<?php

namespace App\Storefront;

use Illuminate\Validation\ValidationException;

class VariantMatrix
{
    public const MAX_AXES = 4;

    public const MAX_VARIANTS = 100;

    public static function combinations(array $axes): array
    {
        if ($axes === []) {
            return [];
        }

        if (count($axes) > self::MAX_AXES) {
            throw self::invalid('Chỉ hỗ trợ tối đa '.self::MAX_AXES.' thuộc tính.');
        }

        $combinations = [[]];
        $names = [];
        foreach ($axes as $axis) {
            $name = trim((string) ($axis['name'] ?? ''));
            $values = $axis['values'] ?? [];
            if ($name === '' || mb_strlen($name) > 50 || isset($names[mb_strtolower($name)])
                || ! is_array($values) || $values === [] || count($values) > self::MAX_VARIANTS) {
                throw self::invalid('Mỗi thuộc tính cần tên riêng và có ít nhất một giá trị.');
            }

            $seen = [];
            $cleanValues = [];
            foreach ($values as $value) {
                $value = is_string($value) ? trim($value) : '';
                $normalized = mb_strtolower($value);
                if ($value === '' || mb_strlen($value) > 50 || str_contains($value, ' / ') || isset($seen[$normalized])) {
                    throw self::invalid('Giá trị trong cùng một thuộc tính phải khác nhau, tối đa 50 ký tự và không chứa dấu “ / ”.');
                }
                $seen[$normalized] = true;
                $cleanValues[] = $value;
            }

            if (count($combinations) * count($cleanValues) > self::MAX_VARIANTS) {
                throw self::invalid('Ma trận chỉ hỗ trợ tối đa '.self::MAX_VARIANTS.' biến thể.');
            }

            $next = [];
            foreach ($combinations as $combination) {
                foreach ($cleanValues as $value) {
                    $next[] = $combination + [$name => $value];
                }
            }

            $names[mb_strtolower($name)] = true;
            $combinations = $next;
        }

        $result = [];
        foreach ($combinations as $options) {
            $result[implode(' / ', $options)] = [
                'option_values' => $options,
                'combination_key' => self::key($options),
            ];
        }

        return $result;
    }

    private static function key(array $options): string
    {
        $identity = [];
        foreach ($options as $name => $value) {
            $identity[mb_strtolower((string) $name)] = mb_strtolower($value);
        }
        ksort($identity);

        return hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
    }

    private static function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['data.variant_axes' => $message]);
    }
}

<?php

namespace App\Services\Tax;

use App\Support\Money;

class TaxFigures
{
    public static function money(mixed $amount): string
    {
        return Money::of($amount);
    }

    public static function rate(mixed $rate): string
    {
        if ($rate === null || $rate === '') {
            return '0.0000';
        }

        $value = trim((string) $rate);
        if (! is_numeric($value)) {
            return '0.0000';
        }

        return bcadd($value, '0', 4);
    }

    public static function add(mixed $left, mixed $right): string
    {
        return bcadd(self::money($left), self::money($right), 2);
    }

    public static function sub(mixed $left, mixed $right): string
    {
        return bcsub(self::money($left), self::money($right), 2);
    }

    public static function same(mixed $left, mixed $right): bool
    {
        return bccomp(self::money($left), self::money($right), 2) === 0;
    }

    public static function percentOf(mixed $base, mixed $rate): string
    {
        $product = bcmul(self::money($base), self::rate($rate), 6);

        return self::money(bcdiv($product, '100', 6));
    }

    public static function percentLabel(mixed $rate): string
    {
        $normalized = self::rate($rate);
        $trimmed = rtrim(rtrim($normalized, '0'), '.');
        if ($trimmed === '' || $trimmed === '-') {
            $trimmed = '0';
        }

        return str_replace('.', ',', $trimmed).'%';
    }
}

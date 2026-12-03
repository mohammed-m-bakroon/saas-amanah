<?php

namespace App\Support;

use NumberFormatter;

/**
 * Money is stored as integer minor units (halalas, cents, fils). This converts
 * between what people type ("1500.5") and the stored integer without floats,
 * using the minor-unit digits in config('tenancy.currencies').
 */
final class Money
{
    /** Largest amount anyone can type: 999,999,999 in major units. */
    private const MAX_WHOLE_DIGITS = 9;

    public static function digits(string $currency): int
    {
        return (int) (((array) config('tenancy.currencies'))[$currency] ?? 2);
    }

    /**
     * Arabic-Indic / Persian digits and the Arabic decimal mark become ASCII;
     * spaces and thousands separators are dropped.
     */
    public static function normalize(string $input): string
    {
        $input = strtr($input, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٫' => '.', '٬' => '', ',' => '', ' ' => '',
        ]);

        return trim($input);
    }

    /**
     * A plain amount with at most the currency's number of decimals: "1500", "1500.5".
     */
    public static function pattern(string $currency): string
    {
        $digits = self::digits($currency);
        $fraction = $digits > 0 ? '(\.\d{1,'.$digits.'})?' : '';

        return '/^\d{1,'.self::MAX_WHOLE_DIGITS.'}'.$fraction.'$/';
    }

    /**
     * "1500.5" SAR → 150050. The input must match pattern() first.
     */
    public static function toMinor(string $amount, string $currency): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) ($whole.str_pad($fraction, self::digits($currency), '0'));
    }

    /**
     * 150050 SAR → "1500.50", 1500 KWD → "1.500" (for exports: plain digits, all decimals, no float rounding).
     */
    public static function toDecimal(int $minor, string $currency): string
    {
        $digits = self::digits($currency);
        $sign = $minor < 0 ? '-' : '';
        $padded = str_pad((string) abs($minor), $digits + 1, '0', STR_PAD_LEFT);

        return $digits === 0 ? $sign.$padded : $sign.substr($padded, 0, -$digits).'.'.substr($padded, -$digits);
    }

    /**
     * 150050 SAR → "1500.5" (for an input field: no separators, no trailing zeros).
     */
    public static function toInput(int $minor, string $currency): string
    {
        $digits = self::digits($currency);
        if ($digits === 0) {
            return (string) $minor;
        }

        $padded = str_pad((string) $minor, $digits + 1, '0', STR_PAD_LEFT);
        $whole = substr($padded, 0, -$digits);
        $fraction = rtrim(substr($padded, -$digits), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    /**
     * A whole amount without decimals: 100 SAR → "SAR 100" / "‏١٠٠ ر.س.‏" (donation buttons).
     */
    public static function formatWhole(int $whole, string $currency, ?string $locale = null): string
    {
        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);

        return (string) $formatter->formatCurrency($whole, $currency);
    }

    /**
     * 150050 SAR → "SAR 1,500.50" / "‏١٬٥٠٠٫٥٠ ر.س.‏" in the current (or given) locale.
     */
    public static function format(int $minor, string $currency, ?string $locale = null): string
    {
        $digits = self::digits($currency);
        $formatter = new NumberFormatter($locale ?? app()->getLocale(), NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $digits);

        return (string) $formatter->formatCurrency($minor / 10 ** $digits, $currency);
    }
}

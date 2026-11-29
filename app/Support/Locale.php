<?php

namespace App\Support;

/**
 * Supported UI languages and their text direction (NFR-07).
 */
final class Locale
{
    /**
     * @return array<string, string> code => native name
     */
    public static function supported(): array
    {
        /** @var array<string, string> */
        return config('app.supported_locales');
    }

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::supported());
    }

    public static function direction(string $locale): string
    {
        return in_array($locale, (array) config('app.rtl_locales'), true) ? 'rtl' : 'ltr';
    }
}

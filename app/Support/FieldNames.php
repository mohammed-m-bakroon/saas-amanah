<?php

namespace App\Support;

/**
 * Field names for validation messages, translated and lower-cased so they read
 * naturally mid-sentence: "The logo field is required." (Arabic has no case.)
 */
final class FieldNames
{
    /**
     * @param  array<string, string>  $labels  field => English label (a lang/*.json key)
     * @return array<string, string>
     */
    public static function for(array $labels): array
    {
        return array_map(fn (string $label): string => mb_strtolower((string) __($label)), $labels);
    }
}

<?php

namespace App\Domain\Donations\Enums;

enum DonationFrequency: string
{
    case Once = 'once';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => __('Once'),
            self::Monthly => __('Monthly'),
        };
    }
}

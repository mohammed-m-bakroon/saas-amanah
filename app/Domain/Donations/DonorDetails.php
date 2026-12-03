<?php

namespace App\Domain\Donations;

use App\Support\Locale;
use Stripe\StripeObject;

/**
 * Who gave, as Stripe Checkout collected it, plus the two choices made on the donation form:
 * hide the name on public pages (FR-18) and the language of the receipt (FR-17). Those two travel
 * in the Checkout metadata Amanah wrote, so they are read back from Stripe like everything else.
 */
final readonly class DonorDetails
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public bool $anonymous = false,
        public ?string $locale = null,
    ) {}

    public static function from(?string $name, ?string $email, ?StripeObject $metadata): self
    {
        $locale = $metadata['locale'] ?? null;

        return new self(
            name: $name !== null && trim($name) !== '' ? trim($name) : null,
            email: $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null,
            anonymous: ($metadata['anonymous'] ?? '0') === '1',
            locale: is_string($locale) && Locale::isSupported($locale) ? $locale : null,
        );
    }
}

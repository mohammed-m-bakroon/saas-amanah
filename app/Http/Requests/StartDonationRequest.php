<?php

namespace App\Http\Requests;

use App\Domain\Donations\Enums\DonationFrequency;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The public donation form (FR-14). `amount` is a preset; a typed `custom_amount` (Arabic digits
 * accepted) replaces it. Whole units of the campaign's currency.
 */
class StartDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // A typed amount wins over a preset (without JavaScript both can be sent).
        $custom = Money::normalize((string) $this->input('custom_amount', ''));

        if ($custom !== '') {
            $this->merge(['amount' => $custom]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:'.(int) config('donations.minimum_amount'), 'max:'.(int) config('donations.maximum_amount')],
            'frequency' => ['required', Rule::enum(DonationFrequency::class)],
            'anonymous' => ['nullable', 'boolean'],
        ];
    }

    /**
     * FR-18: hide the donor's name on public pages.
     */
    public function isAnonymous(): bool
    {
        return $this->boolean('anonymous');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['amount' => __('amount'), 'frequency' => __('how often')];
    }

    public function frequency(): DonationFrequency
    {
        return DonationFrequency::from((string) $this->validated('frequency'));
    }

    /**
     * Whole units ("100").
     */
    public function wholeAmount(): int
    {
        return (int) $this->validated('amount');
    }
}

<?php

namespace Database\Factories;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create donations inside asTenant()/actingAsTenant(). This only makes a row: it does not raise
 * the campaign's total (RecordDonation does that).
 *
 * @extends Factory<Donation>
 */
class DonationFactory extends Factory
{
    protected $model = Donation::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory()->published(),
            'amount' => fake()->numberBetween(1, 500) * 100,
            'currency' => 'SAR',
            'frequency' => DonationFrequency::Once,
            'donor_name' => fake()->name(),
            'donor_email' => fake()->safeEmail(),
            'stripe_reference' => 'cs_test_'.fake()->unique()->bothify('????????????'),
            'paid_at' => now(),
        ];
    }
}

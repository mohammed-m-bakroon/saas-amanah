<?php

namespace Database\Factories;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\RecurringDonation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create monthly gifts inside asTenant()/actingAsTenant().
 *
 * @extends Factory<RecurringDonation>
 */
class RecurringDonationFactory extends Factory
{
    protected $model = RecurringDonation::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory()->published(),
            'amount' => fake()->numberBetween(1, 50) * 100,
            'currency' => 'SAR',
            'donor_name' => fake()->name(),
            'donor_email' => fake()->safeEmail(),
            'stripe_subscription_id' => 'sub_'.fake()->unique()->bothify('????????????'),
            'stripe_customer_id' => 'cus_'.fake()->bothify('????????'),
        ];
    }
}

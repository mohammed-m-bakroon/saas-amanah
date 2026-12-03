<?php

namespace Database\Factories;

use App\Domain\Donors\Models\Donor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create donors inside asTenant()/actingAsTenant(). Only the row: gifts come from DonationFactory
 * (with `donor_id`) or RecordDonation.
 *
 * @extends Factory<Donor>
 */
class DonorFactory extends Factory
{
    protected $model = Donor::class;

    public function definition(): array
    {
        $donatedAt = fake()->dateTimeBetween('-1 year');

        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'donations_count' => 1,
            'first_donated_at' => $donatedAt,
            'last_donated_at' => $donatedAt,
        ];
    }
}

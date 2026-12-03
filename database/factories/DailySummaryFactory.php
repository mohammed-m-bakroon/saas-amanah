<?php

namespace Database\Factories;

use App\Domain\Reporting\Models\DailySummary;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create summaries inside asTenant()/actingAsTenant(). For tests only: real rows come from
 * RefreshDailySummary.
 *
 * @extends Factory<DailySummary>
 */
class DailySummaryFactory extends Factory
{
    protected $model = DailySummary::class;

    public function definition(): array
    {
        return [
            'date' => fake()->unique()->dateTimeBetween('-1 year')->format('Y-m-d'),
            'currency' => 'SAR',
            'donations_count' => 1,
            'amount_total' => fake()->numberBetween(1, 500) * 100,
        ];
    }
}

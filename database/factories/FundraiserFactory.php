<?php

namespace Database\Factories;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Fundraising\Enums\FundraiserStatus;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Create fundraisers inside asTenant()/actingAsTenant(): tenant_id is filled by BelongsToTenant.
 *
 * @extends Factory<Fundraiser>
 */
class FundraiserFactory extends Factory
{
    protected $model = Fundraiser::class;

    public function definition(): array
    {
        return [
            'campaign_id' => Campaign::factory()->published(),
            'user_id' => User::factory(),
            'slug' => 'fundraiser-'.Str::lower(Str::random(8)),
            'title' => fake()->sentence(4),
            'story' => fake()->paragraph(),
            'goal_amount' => 5_000_00,
            'currency' => 'SAR',
        ];
    }

    public function live(): static
    {
        return $this->status(FundraiserStatus::Live);
    }

    public function hidden(): static
    {
        return $this->status(FundraiserStatus::Hidden);
    }

    /** `status` is not mass assignable, so set it after making the model. */
    private function status(FundraiserStatus $status): static
    {
        return $this->afterMaking(function (Fundraiser $fundraiser) use ($status) {
            $fundraiser->status = $status;
        });
    }
}

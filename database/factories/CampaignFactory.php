<?php

namespace Database\Factories;

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create campaigns inside asTenant()/actingAsTenant(): tenant_id is filled by BelongsToTenant.
 *
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    protected $model = Campaign::class;

    public function definition(): array
    {
        return [
            'title' => ['ar' => 'حملة '.fake()->numberBetween(1, 999), 'en' => fake()->sentence(3)],
            'description' => ['ar' => 'وصف الحملة', 'en' => fake()->paragraph()],
            'goal_amount' => fake()->numberBetween(1_000, 100_000) * 100,
            'currency' => 'SAR',
            'ends_at' => now()->addMonth(),
        ];
    }

    public function published(): static
    {
        return $this->status(CampaignStatus::Published);
    }

    /**
     * Supporters may start their own pages; `$approval` = new pages wait for the charity.
     */
    public function withFundraising(bool $approval = true): static
    {
        return $this->state(['fundraising_enabled' => true, 'fundraisers_need_approval' => $approval]);
    }

    public function completed(): static
    {
        return $this->status(CampaignStatus::Completed);
    }

    public function archived(): static
    {
        return $this->status(CampaignStatus::Archived);
    }

    /** `status` is not mass assignable, so set it after making the model. */
    private function status(CampaignStatus $status): static
    {
        return $this->afterMaking(function (Campaign $campaign) use ($status) {
            $campaign->status = $status;
        });
    }
}

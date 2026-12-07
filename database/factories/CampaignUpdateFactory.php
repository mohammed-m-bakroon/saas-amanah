<?php

namespace Database\Factories;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignUpdate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create updates inside asTenant(): tenant_id is filled by BelongsToTenant, and the campaign is made
 * in the same charity unless one is given.
 *
 * @extends Factory<CampaignUpdate>
 */
class CampaignUpdateFactory extends Factory
{
    protected $model = CampaignUpdate::class;

    public function definition(): array
    {
        return [
            'campaign_id' => fn (): int => Campaign::factory()->published()->create()->id,
            'title' => ['ar' => 'تحديث '.fake()->numberBetween(1, 999), 'en' => fake()->sentence(4)],
            'body' => ['ar' => 'وصلنا إلى المرحلة التالية.', 'en' => fake()->paragraph()],
        ];
    }
}

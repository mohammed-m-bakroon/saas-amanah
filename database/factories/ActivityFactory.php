<?php

namespace Database\Factories;

use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Reporting\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Create log entries inside asTenant()/actingAsTenant(). Real entries come from ActivityLog.
 *
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    protected $model = Activity::class;

    public function definition(): array
    {
        return [
            'action' => ActivityAction::SiteUpdated,
            'properties' => [],
        ];
    }
}

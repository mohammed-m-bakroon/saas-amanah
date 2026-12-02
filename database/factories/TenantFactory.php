<?php

namespace Database\Factories;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'subdomain' => fake()->unique()->lexify('charity-??????'),
            'status' => TenantStatus::Active,
            'settings' => ['locale' => 'ar', 'currency' => 'SAR'],
            'onboarded_at' => now(),
            // Like RegisterCharity: a new charity starts on the generic trial (FR-07), so its plan limits apply.
            'trial_ends_at' => now()->addDays((int) config('billing.trial_days')),
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => TenantStatus::Pending, 'onboarded_at' => null]);
    }

    /** Active, but the owner has not finished the onboarding wizard (FR-03). */
    public function notOnboarded(): static
    {
        return $this->state(['onboarded_at' => null]);
    }

    /** No trial and no subscription: the charity has no plan. */
    public function withoutPlan(): static
    {
        return $this->state(['trial_ends_at' => null]);
    }

    public function suspended(): static
    {
        return $this->state(['status' => TenantStatus::Suspended]);
    }
}

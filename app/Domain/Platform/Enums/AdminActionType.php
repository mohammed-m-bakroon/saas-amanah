<?php

namespace App\Domain\Platform\Enums;

/**
 * FR-24: the Super Admin actions written to the admin activity log, with their sentence and icon.
 */
enum AdminActionType: string
{
    case CharitySuspended = 'charity_suspended';
    case CharityReactivated = 'charity_reactivated';
    case DashboardViewed = 'dashboard_viewed';
    case TrialExtended = 'trial_extended';

    /**
     * @param  array<string, mixed>  $properties
     */
    public function sentence(string $admin, string $charity, array $properties): string
    {
        return match ($this) {
            self::CharitySuspended => __(':admin suspended :charity', ['admin' => $admin, 'charity' => $charity]),
            self::CharityReactivated => __(':admin reactivated :charity', ['admin' => $admin, 'charity' => $charity]),
            self::DashboardViewed => __(':admin opened the dashboard of :charity (read-only)', ['admin' => $admin, 'charity' => $charity]),
            self::TrialExtended => __(':admin extended the free trial of :charity by :days days', [
                'admin' => $admin, 'charity' => $charity, 'days' => (int) ($properties['days'] ?? 0),
            ]),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::CharitySuspended => 'warning',
            self::CharityReactivated => 'arrow-path',
            self::DashboardViewed => 'eye',
            self::TrialExtended => 'clock',
        };
    }

    /**
     * Tailwind classes of the icon bubble.
     */
    public function tone(): string
    {
        return match ($this) {
            self::CharitySuspended => 'bg-destructive/10 text-destructive',
            self::CharityReactivated => 'bg-success-bg text-success',
            self::DashboardViewed => 'bg-primary/10 text-primary-hover',
            self::TrialExtended => 'bg-warning-bg text-warning',
        };
    }
}

<?php

namespace App\Domain\Campaigns;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Number;

/**
 * The numbers and words a public campaign card shows (home hero card and campaign list), formatted for
 * the current language.
 */
final class CampaignSummary
{
    /**
     * @return array{url: string, percent: int, funded: string, raised: string, goal: string, time: ?string, action: string}
     */
    public static function for(Campaign $campaign, Tenant $tenant): array
    {
        $locale = app()->getLocale();
        $daysLeft = $campaign->daysLeft();

        return [
            'url' => route('tenant.donate', $campaign),
            'percent' => $campaign->progressPercent(),
            'funded' => __(':percent funded', ['percent' => (string) Number::percentage($campaign->progressPercent(), locale: $locale)]),
            'raised' => Money::format($campaign->raised_amount, $campaign->currency),
            'goal' => Money::format($campaign->goal_amount, $campaign->currency),
            'time' => match (true) {
                $daysLeft === null => null,
                $daysLeft === 0 => __('Last day to give'),
                default => trans_choice('{1} :count day left|[2,*] :count days left', $daysLeft, ['count' => (string) Number::format($daysLeft, locale: $locale)]),
            },
            'action' => $tenant->showsDonationForm() ? __('Donate') : __('View campaign'),
        ];
    }
}

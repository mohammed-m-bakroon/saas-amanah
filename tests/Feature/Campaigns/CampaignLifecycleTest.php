<?php

/*
| FR-12 status machine and FR-13 progress, plus the money conversion campaigns rely on.
*/

use App\Domain\Campaigns\Enums\CampaignStatus;
use App\Domain\Campaigns\Exceptions\InvalidCampaignTransition;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Money;

beforeEach(function () {
    actingAsTenant(Tenant::factory()->create());
});

describe('status transitions', function () {
    it('moves forward one step at a time', function () {
        $campaign = Campaign::factory()->create();
        expect($campaign->status)->toBe(CampaignStatus::Draft);

        foreach ([CampaignStatus::Published, CampaignStatus::Completed, CampaignStatus::Archived] as $next) {
            $campaign->transitionTo($next);
            expect($campaign->fresh()->status)->toBe($next);
        }
    });

    it('refuses to skip or go back', function (CampaignStatus $from, CampaignStatus $to) {
        $campaign = Campaign::factory()->create();
        $campaign->status = $from;
        $campaign->save();

        expect(fn () => $campaign->transitionTo($to))->toThrow(InvalidCampaignTransition::class)
            ->and($campaign->fresh()->status)->toBe($from);
    })->with([
        'draft → completed' => [CampaignStatus::Draft, CampaignStatus::Completed],
        'draft → archived' => [CampaignStatus::Draft, CampaignStatus::Archived],
        'published → draft' => [CampaignStatus::Published, CampaignStatus::Draft],
        'completed → published' => [CampaignStatus::Completed, CampaignStatus::Published],
        'archived → draft' => [CampaignStatus::Archived, CampaignStatus::Draft],
    ]);

    it('does not publish a campaign whose end date has passed', function () {
        $campaign = Campaign::factory()->create(['ends_at' => now()->subDay()]);

        expect(fn () => $campaign->transitionTo(CampaignStatus::Published))->toThrow(InvalidCampaignTransition::class);
    });

    it('keeps status and raised amount out of mass assignment', function () {
        // Factories skip $fillable, so use fill() like request data would.
        $campaign = Campaign::factory()->make()->fill(['status' => 'published', 'raised_amount' => 999]);
        $campaign->save();

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Draft)
            ->and($campaign->fresh()->raised_amount)->toBe(0);
    });

    it('only allows editing drafts and published campaigns', function () {
        expect(CampaignStatus::Draft->isEditable())->toBeTrue()
            ->and(CampaignStatus::Published->isEditable())->toBeTrue()
            ->and(CampaignStatus::Completed->isEditable())->toBeFalse()
            ->and(CampaignStatus::Archived->isEditable())->toBeFalse();
    });
});

it('computes progress from the stored total, capped at 100', function (int $raised, int $goal, int $percent) {
    $campaign = new Campaign;
    $campaign->raised_amount = $raised;
    $campaign->goal_amount = $goal;

    expect($campaign->progressPercent())->toBe($percent);
})->with([
    [0, 10_000, 0],
    [2_550, 10_000, 25],
    [10_000, 10_000, 100],
    [25_000, 10_000, 100],
    [500, 0, 0],
]);

it('stores title and description per language', function () {
    $campaign = Campaign::factory()->create([
        'title' => ['ar' => 'كسوة الشتاء', 'en' => 'Winter clothes'],
    ]);

    app()->setLocale('ar');
    expect($campaign->fresh()->title)->toBe('كسوة الشتاء');

    app()->setLocale('en');
    expect($campaign->fresh()->title)->toBe('Winter clothes');
});

describe('money', function () {
    it('converts typed amounts to minor units without floats', function (string $typed, string $currency, int $minor) {
        expect(Money::toMinor($typed, $currency))->toBe($minor);
    })->with([
        ['1500', 'SAR', 150_000],
        ['1500.5', 'SAR', 150_050],
        ['0.07', 'USD', 7],
        ['1.5', 'KWD', 1_500],
        ['1.234', 'KWD', 1_234],
    ]);

    it('shows minor units as an input value', function (int $minor, string $currency, string $input) {
        expect(Money::toInput($minor, $currency))->toBe($input);
    })->with([
        [150_000, 'SAR', '1500'],
        [150_050, 'SAR', '1500.5'],
        [7, 'USD', '0.07'],
        [1_500, 'KWD', '1.5'],
    ]);

    it('accepts Arabic digits and separators', function () {
        expect(Money::normalize(' ١٬٥٠٠٫٥ '))->toBe('1500.5')
            ->and(Money::normalize('1,500'))->toBe('1500');
    });

    it('limits decimals to the currency', function () {
        expect(preg_match(Money::pattern('SAR'), '10.55'))->toBe(1)
            ->and(preg_match(Money::pattern('SAR'), '10.555'))->toBe(0)
            ->and(preg_match(Money::pattern('KWD'), '10.555'))->toBe(1)
            ->and(preg_match(Money::pattern('SAR'), '-5'))->toBe(0)
            ->and(preg_match(Money::pattern('SAR'), '1e5'))->toBe(0);
    });

    it('formats amounts for display in the current language', function () {
        expect(Money::format(150_050, 'USD', 'en'))->toBe('$1,500.50')
            ->and(Money::format(1_500, 'KWD', 'en'))->toContain('1.500');
    });
});

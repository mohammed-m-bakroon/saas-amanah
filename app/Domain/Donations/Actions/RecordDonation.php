<?php

namespace App\Domain\Donations\Actions;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Store one paid donation and add it to the campaign's raised_amount in the same transaction
 * (FR-13 reads that total). The Stripe reference is unique, so recording the same payment twice
 * (a repeated or overlapping webhook) does nothing and returns null (NFR-03).
 */
final class RecordDonation
{
    public function handle(
        Campaign $campaign,
        int $amount,
        string $currency,
        DonationFrequency $frequency,
        string $stripeReference,
        ?string $donorName = null,
        ?string $donorEmail = null,
        ?RecurringDonation $recurring = null,
        ?Carbon $paidAt = null,
    ): ?Donation {
        if (Donation::query()->where('stripe_reference', $stripeReference)->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($campaign, $amount, $currency, $frequency, $stripeReference, $donorName, $donorEmail, $recurring, $paidAt): Donation {
                $donation = Donation::create([
                    'campaign_id' => $campaign->id,
                    'recurring_donation_id' => $recurring?->id,
                    'amount' => $amount,
                    'currency' => $currency,
                    'frequency' => $frequency,
                    'donor_name' => $donorName,
                    'donor_email' => $donorEmail,
                    'stripe_reference' => $stripeReference,
                    'paid_at' => $paidAt ?? now(),
                ]);

                // Amounts in another currency cannot be added to the goal (never happens: checkout uses the campaign's).
                if (strtoupper($currency) === $campaign->currency) {
                    Campaign::query()->whereKey($campaign->id)->increment('raised_amount', $amount);
                } else {
                    Log::warning('Donation currency differs from its campaign; total not raised.', ['donation' => $donation->id]);
                }

                return $donation;
            });
        } catch (UniqueConstraintViolationException) {
            // Another worker recorded the same payment a moment ago.
            return null;
        }
    }
}

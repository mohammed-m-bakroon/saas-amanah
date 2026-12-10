<?php

namespace App\Domain\Donations\Actions;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\DonorDetails;
use App\Domain\Donations\Enums\DonationFrequency;
use App\Domain\Donations\Jobs\GenerateReceiptPdf;
use App\Domain\Donations\Jobs\SendReceiptEmail;
use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Models\RecurringDonation;
use App\Domain\Donors\Actions\AttachDonor;
use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Fundraising\Notifications\FundraiserGiftReceived;
use App\Domain\Reporting\Jobs\UpdateDailySummary;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Store one paid donation and add it to the campaign's raised_amount in the same transaction
 * (FR-13 reads that total). The Stripe reference is unique, so recording the same payment twice
 * (a repeated or overlapping webhook) does nothing and returns null (NFR-03).
 *
 * A new donation starts its receipt (FR-17): the PDF job, then the email job. Only a new donation
 * does, so a repeated webhook never sends a second receipt. It also refreshes its day in the
 * dashboard summaries (FR-22).
 *
 * A gift made on a supporter's fundraising page (`$fundraiser`, a page of the same campaign) is linked to it
 * and added to the page's total and gift count in the same transaction, on top of the campaign's total.
 */
final class RecordDonation
{
    public function handle(
        Campaign $campaign,
        int $amount,
        string $currency,
        DonationFrequency $frequency,
        string $stripeReference,
        DonorDetails $donor = new DonorDetails,
        ?RecurringDonation $recurring = null,
        ?Carbon $paidAt = null,
        ?Fundraiser $fundraiser = null,
    ): ?Donation {
        if (Donation::query()->where('stripe_reference', $stripeReference)->exists()) {
            return null;
        }

        if ($fundraiser !== null && $fundraiser->campaign_id !== $campaign->id) {
            Log::warning('Fundraiser belongs to another campaign; gift not linked to it.', ['fundraiser' => $fundraiser->id]);
            $fundraiser = null;
        }

        try {
            $donation = DB::transaction(function () use ($campaign, $amount, $currency, $frequency, $stripeReference, $donor, $recurring, $paidAt, $fundraiser): Donation {
                $paidAt ??= now();
                // FR-20: rolled back with the donation if this payment turns out to be recorded already.
                $donorRow = app(AttachDonor::class)->handle($donor->email, $donor->name, $paidAt);

                $donation = Donation::create([
                    'campaign_id' => $campaign->id,
                    'donor_id' => $donorRow?->id,
                    'recurring_donation_id' => $recurring?->id,
                    'fundraiser_id' => $fundraiser?->id,
                    'amount' => $amount,
                    'currency' => $currency,
                    'frequency' => $frequency,
                    'donor_name' => $donor->name,
                    'donor_email' => $donor->email,
                    'is_anonymous' => $donor->anonymous,
                    'locale' => $donor->locale,
                    'stripe_reference' => $stripeReference,
                    'paid_at' => $paidAt,
                ]);

                // Amounts in another currency cannot be added to the goal (never happens: checkout uses the campaign's).
                if (strtoupper($currency) === $campaign->currency) {
                    Campaign::query()->whereKey($campaign->id)->increment('raised_amount', $amount);

                    if ($fundraiser !== null) {
                        Fundraiser::query()->whereKey($fundraiser->id)->incrementEach(['raised_amount' => $amount, 'donations_count' => 1]);
                    }
                } else {
                    Log::warning('Donation currency differs from its campaign; total not raised.', ['donation' => $donation->id]);
                }

                return $donation;
            });
        } catch (UniqueConstraintViolationException) {
            // Another worker recorded the same payment a moment ago.
            return null;
        }

        // Dispatched with the charity bound (webhook job or thanks page): QueueTenancy carries it along the chain.
        Bus::chain([
            new GenerateReceiptPdf($donation->id),
            new SendReceiptEmail($donation->id),
        ])->dispatch();

        // Peer-to-peer: tell the supporter someone gave on their page (not when they gave themselves).
        if ($fundraiser !== null && $donation->fundraiser_id !== null
            && mb_strtolower((string) $donor->email) !== mb_strtolower($fundraiser->user->email)) {
            $fundraiser->user->notify(new FundraiserGiftReceived($fundraiser->id, $donation->id));
        }

        // FR-22: the dashboard's summary of that day.
        UpdateDailySummary::dispatch($donation->paid_at->copy()->utc()->toDateString());

        return $donation;
    }
}

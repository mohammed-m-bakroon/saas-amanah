<?php

namespace App\Domain\Donations\Jobs;

use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Notifications\DonationReceipt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * FR-17, step 2 of 2: email the receipt to the donor, in the donor's language. Sent once:
 * `receipt_sent_at` is checked first and set after sending.
 */
class SendReceiptEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public int $donationId) {}

    public function handle(): void
    {
        $donation = Donation::query()->find($this->donationId);

        if ($donation === null || $donation->receipt_sent_at !== null || $donation->donor_email === null) {
            return;
        }

        Notification::route('mail', $donation->donor_email)
            ->notify((new DonationReceipt($donation))->locale($donation->receiptLocale()));

        $donation->forceFill(['receipt_sent_at' => now()])->save();
    }
}

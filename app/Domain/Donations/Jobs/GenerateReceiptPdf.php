<?php

namespace App\Domain\Donations\Jobs;

use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Receipts\ReceiptGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * FR-17, step 1 of 2: number the receipt and store its PDF. Chained before SendReceiptEmail by
 * RecordDonation; the charity is bound by QueueTenancy. Safe to run again: the number and the file
 * are kept once made.
 */
class GenerateReceiptPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $donationId) {}

    public function handle(ReceiptGenerator $receipts): void
    {
        $donation = Donation::query()->find($this->donationId);

        if ($donation !== null) {
            $receipts->ensure($donation);
        }
    }
}

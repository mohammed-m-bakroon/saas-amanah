<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Donations\Models\Donation;
use App\Domain\Donations\Receipts\ReceiptGenerator;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-17: the "Download receipt" link from the donor's email. The route is signed, so only the
 * link Amanah sent works; route model binding is tenant-scoped, so it only finds this charity's
 * donations. A missing PDF is made now.
 */
class ReceiptController
{
    public function show(Donation $donation, ReceiptGenerator $receipts): StreamedResponse
    {
        $path = $receipts->ensure($donation);

        return Storage::disk(Donation::RECEIPT_DISK)->download($path, $donation->receiptCode().'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

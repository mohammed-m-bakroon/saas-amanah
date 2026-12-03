<?php

namespace App\Domain\Donors\Jobs;

use App\Domain\Donations\Models\Donation;
use App\Domain\Donors\Notifications\DonationsExportReady;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Localizable;
use RuntimeException;

/**
 * FR-21: the charity's donations between two dates as a CSV file, built in the background (rows
 * are read with lazy(), so a big year never fills the memory) and stored on the private disk.
 * The member who asked gets an email with a signed link (ExportController). Files are removed
 * after EXPORT_DAYS days (routes/console.php).
 */
class ExportDonations implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public const DISK = 'local';

    public const EXPORT_DAYS = 7;

    public int $tries = 2;

    public function __construct(
        public int $userId,
        public string $from,
        public string $to,
        public string $locale,
    ) {}

    public function handle(TenantManager $tenants): void
    {
        $tenant = $tenants->current();
        $user = User::query()->find($this->userId);

        // The member may have left the charity since asking.
        if ($tenant === null || $user === null || ! $user->isMemberOf($tenant)) {
            return;
        }

        $file = 'donations-'.$this->from.'-to-'.$this->to.'-'.Str::lower(Str::random(20)).'.csv';
        $path = 'exports/'.$tenant->id.'/'.$file;

        $this->withLocale($this->locale, fn () => $this->write($path));

        $user->notify((new DonationsExportReady($tenant, $file, $this->from, $this->to))->locale($this->locale));
    }

    private function write(string $path): void
    {
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(dirname($path));

        $stream = fopen($disk->path($path), 'w') ?: throw new RuntimeException('Cannot write the export file.');

        try {
            // Byte order mark: Excel then reads Arabic names as UTF-8.
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, [
                __('Date'), __('Receipt number'), __('Donor'), __('Email'), __('Anonymous'), __('Campaign'),
                __('How often'), __('Amount'), __('Currency'), __('Payment reference'),
            ], escape: '');

            Donation::query()
                ->with(['campaign', 'tenant'])
                ->whereBetween('paid_at', [Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->to)->endOfDay()])
                ->orderBy('paid_at')
                ->orderBy('id')
                ->lazy(500)
                ->each(function (Donation $donation) use ($stream): void {
                    fputcsv($stream, array_map(self::safeCell(...), [
                        $donation->paid_at->format('Y-m-d H:i'),
                        $donation->receiptCode() ?? '',
                        $donation->donor_name ?? '',
                        $donation->donor_email ?? '',
                        $donation->is_anonymous ? __('Yes') : __('No'),
                        $donation->campaign !== null ? $donation->campaign->title : '',
                        $donation->frequency->label(),
                        Money::toDecimal($donation->amount, $donation->currency),
                        $donation->currency,
                        $donation->stripe_reference,
                    ]), escape: '');
                });
        } finally {
            fclose($stream);
        }
    }

    /**
     * CSV injection: a cell starting with = + - @ (or a tab/CR) runs as a formula in Excel.
     * Donor names come from strangers, so such cells get a leading apostrophe.
     */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}

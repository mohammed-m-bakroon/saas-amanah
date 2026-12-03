<?php

namespace App\Domain\Donations\Receipts;

use App\Domain\Donations\Models\Donation;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Locale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use Mpdf\Mpdf;

/**
 * FR-17: the donor's PDF receipt. Each charity numbers its receipts 1, 2, 3…: the number is taken
 * from tenants.last_receipt_number while that row is locked, so two gifts paid at the same moment
 * never share a number, and a donation keeps the number it got (running twice changes nothing).
 * mPDF is used because it joins and orders Arabic letters correctly.
 */
final class ReceiptGenerator
{
    use Localizable;

    /** Widest logo put into a receipt, in pixels (printed at most ~5 cm wide). */
    private const LOGO_WIDTH = 400;

    /**
     * Give the donation its number and store its PDF, unless both exist already.
     * Returns the path on Donation::RECEIPT_DISK.
     */
    public function ensure(Donation $donation): string
    {
        $this->assignNumber($donation);

        $disk = Storage::disk(Donation::RECEIPT_DISK);
        if ($donation->receipt_path !== null && $disk->exists($donation->receipt_path)) {
            return $donation->receipt_path;
        }

        $path = 'receipts/'.$donation->tenant_id.'/'.$donation->receiptCode().'.pdf';
        $disk->put($path, $this->render($donation));
        $donation->forceFill(['receipt_path' => $path])->save();

        return $path;
    }

    /**
     * The PDF itself, in the donor's language.
     */
    public function render(Donation $donation): string
    {
        $locale = $donation->receiptLocale();

        return $this->withLocale($locale, function () use ($donation, $locale): string {
            $tempDir = storage_path('framework/cache/mpdf');
            File::ensureDirectoryExists($tempDir);

            $pdf = new Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'tempDir' => $tempDir,
                'default_font' => 'dejavusans',
                'autoScriptToLang' => true,
                'autoLangToFont' => true,
                'margin_top' => 0,
                'margin_left' => 0,
                'margin_right' => 0,
            ]);
            $pdf->SetDirectionality(Locale::direction($locale));
            $pdf->SetTitle(__('Donation receipt').' '.$donation->receiptCode());

            $tenant = Tenant::query()->findOrFail($donation->tenant_id);

            $pdf->WriteHTML(view('receipts.pdf', [
                'donation' => $donation,
                'tenant' => $tenant,
                'campaign' => $donation->campaign()->first(),
                'logo' => $this->logoFile($tenant),
                'direction' => Locale::direction($locale),
            ])->render());

            return $pdf->Output('', 'S');
        });
    }

    private function assignNumber(Donation $donation): void
    {
        if ($donation->receipt_number !== null) {
            return;
        }

        DB::transaction(function () use ($donation): void {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($donation->tenant_id);
            $fresh = Donation::query()->lockForUpdate()->findOrFail($donation->id);

            // Another worker numbered it while this one waited for the lock.
            if ($fresh->receipt_number !== null) {
                $donation->receipt_number = $fresh->receipt_number;

                return;
            }

            $number = $tenant->last_receipt_number + 1;
            $tenant->forceFill(['last_receipt_number' => $number])->save();
            $donation->forceFill(['receipt_number' => $number])->save();
        });
    }

    /**
     * The logo as a local file (mPDF never fetches URLs here). Only files on the logo disk.
     */
    private function logoFile(Tenant $tenant): ?string
    {
        $path = $tenant->logoPath();
        $disk = Storage::disk(Tenant::LOGO_DISK);

        if ($path === null || str_contains($path, '..') || ! $disk->exists($path)) {
            return null;
        }

        $source = $disk->path($path);

        return $this->smallLogo($source) ?? $source;
    }

    /**
     * A copy at most LOGO_WIDTH pixels wide: uploaded logos can be 2 MB, which would make every
     * receipt email that heavy. Kept in the mPDF cache, named after the file's content.
     */
    private function smallLogo(string $source): ?string
    {
        $size = @getimagesize($source);
        if (! function_exists('imagescale') || $size === false || $size[0] <= self::LOGO_WIDTH) {
            return null;
        }

        $target = storage_path('framework/cache/mpdf/logo-'.md5_file($source).'.png');
        if (is_file($target)) {
            return $target;
        }

        $image = @imagecreatefromstring((string) file_get_contents($source));
        $small = $image === false ? false : imagescale($image, self::LOGO_WIDTH);
        if ($small === false) {
            return null;
        }

        imagealphablending($small, false);
        imagesavealpha($small, true);

        return imagepng($small, $target, 9) ? $target : null;
    }
}

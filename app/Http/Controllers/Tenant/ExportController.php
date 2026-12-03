<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Donors\Jobs\ExportDonations;
use App\Domain\Tenancy\TenantManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-21: the link from the "export is ready" email. Signed and expiring, behind the dashboard's
 * login and membership checks; only this charity's export folder is ever read.
 */
class ExportController
{
    public function show(string $file, TenantManager $tenants): StreamedResponse
    {
        $tenant = $tenants->current() ?? abort(404);
        Gate::authorize('viewDonors', $tenant);

        // The route only lets through a plain file name; basename() is a second guard against "../".
        $path = 'exports/'.$tenant->id.'/'.basename($file);
        $disk = Storage::disk(ExportDonations::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, preg_replace('/-[a-z0-9]{20}\.csv$/', '.csv', basename($file)), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

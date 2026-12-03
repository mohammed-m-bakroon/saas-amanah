<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Platform\PlatformMetrics;
use App\Domain\Platform\PriceCatalog;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Contracts\View\View;

/**
 * FR-24: the Super Admin's overview: charities, MRR, missing payments, donation volume.
 */
class OverviewController
{
    private const NEWEST_CHARITIES = 5;

    public function __invoke(PriceCatalog $prices): View
    {
        return view('platform.overview', [
            'metrics' => PlatformMetrics::compute($prices),
            'newest' => Tenant::query()->latest()->latest('id')->limit(self::NEWEST_CHARITIES)->get(),
        ]);
    }
}

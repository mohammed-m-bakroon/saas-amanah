<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * /privacy and /terms on a charity's site: plain-language pages written by Amanah for every charity
 * (how donations, receipts and personal data work here), with the charity's name and contact email.
 */
class LegalPageController
{
    /** Shown as "Last updated" on both pages; change it whenever their text changes. */
    public const LAST_UPDATED = '2026-12-07';

    public function privacy(TenantManager $tenants): View
    {
        return $this->page($tenants, 'privacy');
    }

    public function terms(TenantManager $tenants): View
    {
        return $this->page($tenants, 'terms');
    }

    private function page(TenantManager $tenants, string $page): View
    {
        $tenant = $tenants->current() ?? abort(404);

        return view('tenant.legal', [
            'tenant' => $tenant,
            'page' => $page,
            'contactEmail' => $tenant->site()->email(),
            'lastUpdated' => Carbon::parse(self::LAST_UPDATED),
        ]);
    }
}

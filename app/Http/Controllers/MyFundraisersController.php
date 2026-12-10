<?php

namespace App\Http\Controllers;

use App\Domain\Fundraising\Models\Fundraiser;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Scopes\TenantScope;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * Peer-to-peer: a supporter's own pages across every charity, on the central domain (/my-fundraisers).
 * A cross-tenant read, limited to the signed-in user's rows. Pages of suspended charities are left out
 * (their sites answer 403). Home for supporters who are no charity's member (User::homeUrl()).
 */
class MyFundraisersController
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $fundraisers = Fundraiser::withoutTenancy()
            ->where('user_id', $user->id)
            ->whereHas('tenant', fn (Builder $query) => $query->where('status', '!=', TenantStatus::Suspended))
            ->with([
                'tenant',
                'campaign' => fn (BelongsTo $query) => $query->withoutGlobalScope(TenantScope::class),
            ])
            ->latest()->latest('id')
            ->get();

        return view('my-fundraisers', ['fundraisers' => $fundraisers]);
    }
}

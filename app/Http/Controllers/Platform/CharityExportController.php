<?php

namespace App\Http\Controllers\Platform;

use App\Domain\Donors\Jobs\ExportDonations;
use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Platform\Charities;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-24: the charities list as a CSV file (opens in Excel), with the same search and status
 * filter as the page. It holds Owners' emails, so every export is written to the admin log.
 */
class CharityExportController
{
    public function __invoke(Request $request): StreamedResponse
    {
        Gate::authorize('administer-platform');

        $search = (string) $request->query('search', '');
        $status = (string) $request->query('status', '');

        /** @var User $admin */
        $admin = $request->user();
        AdminAction::record(AdminActionType::CharitiesExported, $admin, null, array_filter(['search' => $search, 'status' => $status]));

        return response()->streamDownload(function () use ($search, $status): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM: Excel shows Arabic names correctly.
            fputcsv($out, [
                __('Charity'), __('Site'), __('Status'), __('Plan'), __('Members'), __('Owners'), __('Trial ends'), __('Joined'),
            ]);

            Charities::filtered($search, $status)->lazy(200)->each(function (Tenant $tenant) use ($out): void {
                fputcsv($out, array_map(ExportDonations::safeCell(...), [
                    $tenant->name,
                    $tenant->subdomain.'.'.config('tenancy.central_domain'),
                    $tenant->status->label(),
                    $tenant->currentPlan()?->name() ?? __('No plan'),
                    (string) $tenant->users_count,
                    $tenant->owners()->pluck('email')->implode(' '),
                    $tenant->trial_ends_at?->toDateString() ?? '',
                    $tenant->created_at?->toDateString() ?? '',
                ]));
            });

            fclose($out);
        }, 'charities-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

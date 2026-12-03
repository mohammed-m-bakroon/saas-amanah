<?php

namespace App\Livewire\Tenant;

use App\Domain\Donations\Models\Donation;
use App\Domain\Donors\Jobs\ExportDonations;
use App\Domain\Donors\Models\Donor;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Support\Money;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * FR-20: the charity's donors, latest gift first, with what each gave in total (per currency).
 * Cursor pagination keeps every page as fast as the first. FR-21: export the donations of a date
 * range as CSV in the background; the file arrives by email. Every member may look and export;
 * both work while the charity is read-only (nothing is changed, and the data is the charity's).
 *
 * @property-read Tenant $tenant
 * @property-read CursorPaginator<int, Donor> $donors
 * @property-read array<int, array{totals: list<string>, anonymous: bool}> $summaries
 */
#[Layout('components.layouts.dashboard')]
class Donors extends Component
{
    public const PER_PAGE = 25;

    /** Exports one member may start per minute. */
    public const EXPORTS_PER_MINUTE = 3;

    #[Url(except: '')]
    public string $search = '';

    #[Url(as: 'cursor', except: '')]
    public string $pageCursor = '';

    public string $from = '';

    public string $to = '';

    public ?string $status = null;

    public function mount(): void
    {
        $this->authorize('viewDonors', $this->tenant);

        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->toDateString();
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    /**
     * @return CursorPaginator<int, Donor>
     */
    #[Computed]
    public function donors(): CursorPaginator
    {
        $needle = trim($this->search);
        $like = '%'.addcslashes(mb_strtolower($needle), '%_\\').'%';

        return Donor::query()
            ->when($needle !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw('LOWER(name) LIKE ?', [$like])
                ->orWhere('email', 'like', $like)))
            ->orderByDesc('last_donated_at')
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE, cursor: Cursor::fromEncoded($this->pageCursor));
    }

    /**
     * Totals of the donors on this page, one query: "SAR 1,500.00" per currency they gave in,
     * and whether any of their gifts asked to hide the name in public.
     *
     * @return array<int, array{totals: list<string>, anonymous: bool}>
     */
    #[Computed]
    public function summaries(): array
    {
        $ids = collect($this->donors->items())->pluck('id')->all();
        $summaries = [];

        Donation::query()
            ->whereIn('donor_id', $ids)
            ->selectRaw('donor_id, currency, SUM(amount) as total, MAX(is_anonymous) as anonymous')
            ->groupBy('donor_id', 'currency')
            ->orderBy('currency')
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$summaries): void {
                $donorId = (int) $row->donor_id;
                $summaries[$donorId] ??= ['totals' => [], 'anonymous' => false];
                $summaries[$donorId]['totals'][] = Money::format((int) $row->total, (string) $row->currency);
                $summaries[$donorId]['anonymous'] = $summaries[$donorId]['anonymous'] || (bool) $row->anonymous;
            });

        return $summaries;
    }

    public function updatedSearch(): void
    {
        $this->pageCursor = '';
    }

    #[AllowedWhenReadOnly]
    public function showPage(string $cursor): void
    {
        $this->pageCursor = Cursor::fromEncoded($cursor) !== null ? $cursor : '';
        unset($this->donors, $this->summaries);
    }

    #[AllowedWhenReadOnly]
    public function clearSearch(): void
    {
        $this->search = '';
        $this->pageCursor = '';
        unset($this->donors, $this->summaries);
    }

    #[AllowedWhenReadOnly(storesNothing: false)]
    public function export(): void
    {
        $this->authorize('viewDonors', $this->tenant);

        $this->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [], ['from' => __('start date'), 'to' => __('end date')]);

        $key = 'donations-export:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, self::EXPORTS_PER_MINUTE)) {
            $this->addError('from', __('Too many exports. Please wait a minute and try again.'));

            return;
        }
        RateLimiter::hit($key);

        ExportDonations::dispatch((int) auth()->id(), $this->from, $this->to, app()->getLocale());
        app(ActivityLog::class)->record(ActivityAction::DonationsExported, properties: ['from' => $this->from, 'to' => $this->to]);

        $this->status = __('We are preparing your file. We will email you a download link in a few minutes.');
    }

    public function render(): View
    {
        return view('livewire.tenant.donors')->title(__('Donors'));
    }
}

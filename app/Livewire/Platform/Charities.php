<?php

namespace App\Livewire\Platform;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Scopes\TenantScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * FR-24: every charity on the platform, searchable by name, subdomain or a member's email,
 * filterable by status. Super Admins only (route middleware + checks here).
 */
#[Layout('components.layouts.admin')]
class Charities extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('administer-platform');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Tenant>
     */
    #[Computed]
    public function charities(): LengthAwarePaginator
    {
        $this->authorize('administer-platform');

        return self::filtered($this->search, $this->status)->paginate(self::PER_PAGE);
    }

    /**
     * Charities matching the search (name, subdomain or a member's email) and status, newest
     * first, with member counts and subscriptions. Also used by the CSV export (FR-24).
     *
     * @return Builder<Tenant>
     */
    public static function filtered(string $search, string $status): Builder
    {
        $search = trim($search);
        $status = TenantStatus::tryFrom($status);

        return Tenant::query()
            ->withCount('users')
            // Plans are read from the subscriptions; no charity is bound here, so lift the tenant scope.
            ->with(['subscriptions' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)->with('items')])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($search)).'%';
                $query->where(fn (Builder $inner) => $inner
                    ->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhere('subdomain', 'like', $like)
                    ->orWhereHas('users', fn (Builder $users) => $users->where('email', 'like', $like)));
            })
            ->latest()
            ->latest('id');
    }

    public function render(): View
    {
        return view('livewire.platform.charities')->title(__('Charities'));
    }
}

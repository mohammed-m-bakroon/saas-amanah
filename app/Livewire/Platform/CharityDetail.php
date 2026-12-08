<?php

namespace App\Livewire\Platform;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Donations\Models\Donation;
use App\Domain\Platform\Actions\ExtendTrial;
use App\Domain\Platform\Actions\ReactivateCharity;
use App\Domain\Platform\Actions\ResendVerification;
use App\Domain\Platform\Actions\SuspendCharity;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Reporting\Models\Activity;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Cashier\Subscription as CashierSubscription;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * FR-24: one charity seen by a Super Admin (owners, plan, Stripe, numbers) with suspend and
 * reactivate. Tenant data is read with the charity bound (runAs), never through a loose query.
 *
 * @property-read Tenant $tenant
 * @property-read Collection<int, AdminAction> $history
 * @property-read Collection<int, Activity> $activity
 */
#[Layout('components.layouts.admin')]
class CharityDetail extends Component
{
    public const REASON_MAX = 500;

    public const HISTORY_LIMIT = 10;

    public const ACTIVITY_LIMIT = 10;

    #[Locked]
    public int $tenantId;

    public string $reason = '';

    public ?string $status = null;

    public function mount(Tenant $tenant): void
    {
        $this->authorize('administer-platform');
        $this->tenantId = $tenant->id;
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return Tenant::query()->findOrFail($this->tenantId);
    }

    /**
     * @return array{owners: Collection<int, User>, members: int, subscription: CashierSubscription|null, campaigns: int, published: int, donations: int, totals: array<int>} totals: currency => minor units
     */
    #[Computed]
    public function details(): array
    {
        $tenant = $this->tenant;

        return app(TenantManager::class)->runAs($tenant, fn (): array => [
            'owners' => $tenant->owners(),
            'members' => $tenant->users()->count(),
            'subscription' => $tenant->subscription(),
            'campaigns' => Campaign::query()->count(),
            'published' => Campaign::query()->published()->count(),
            'donations' => Donation::query()->count(),
            'totals' => Donation::query()->selectRaw('currency, SUM(amount) as total')->groupBy('currency')->orderBy('currency')
                ->toBase()->pluck('total', 'currency')->map(fn (mixed $total): int => (int) $total)->all(),
        ]);
    }

    public function suspend(SuspendCharity $suspend): void
    {
        $this->authorize('administer-platform');
        $this->reason = trim($this->reason);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:'.self::REASON_MAX]], attributes: ['reason' => __('reason')]);

        $tenant = $this->tenant;
        if (! in_array($tenant->status, [TenantStatus::Active, TenantStatus::ReadOnly], true)) {
            $this->addError('reason', __('Only active or read-only charities can be suspended.'));

            return;
        }

        /** @var User $admin */
        $admin = auth()->user();
        $suspend->handle($tenant, $admin, $this->reason);

        $this->reset('reason');
        unset($this->tenant, $this->history);
        $this->status = __(':charity is suspended. Its Owners were emailed.', ['charity' => $tenant->name]);
    }

    public function reactivate(ReactivateCharity $reactivate): void
    {
        $this->authorize('administer-platform');

        $tenant = $this->tenant;
        if ($tenant->status !== TenantStatus::Suspended) {
            return;
        }

        /** @var User $admin */
        $admin = auth()->user();
        $reactivate->handle($tenant, $admin);

        unset($this->tenant, $this->history);
        $this->status = __(':charity is reactivated. Its Owners were emailed.', ['charity' => $tenant->name]);
    }

    public function resendVerification(ResendVerification $resend): void
    {
        $this->authorize('administer-platform');

        $tenant = $this->tenant;
        if ($tenant->status !== TenantStatus::Pending) {
            return;
        }

        if (! ResendVerification::available($tenant)) {
            $this->status = __('The verification email was resent a few minutes ago. Please wait before sending it again.');

            return;
        }

        /** @var User $admin */
        $admin = auth()->user();
        $sent = $resend->handle($tenant, $admin);

        unset($this->history);
        $this->status = trans_choice('The verification email was sent again to :count Owner.|The verification email was sent again to :count Owners.', $sent);
    }

    public function extendTrial(int $days, ExtendTrial $extend): void
    {
        $this->authorize('administer-platform');

        $tenant = $this->tenant;
        if (! in_array($days, ExtendTrial::DAYS, true) || ! ExtendTrial::canExtend($tenant, app(TenantManager::class))) {
            return;
        }

        /** @var User $admin */
        $admin = auth()->user();
        $extend->handle($tenant, $admin, $days);

        unset($this->tenant, $this->details, $this->history);
        $this->status = __('The free trial of :charity now ends on :date.', [
            'charity' => $tenant->name,
            'date' => $this->tenant->trial_ends_at?->translatedFormat('j F Y'),
        ]);
    }

    /**
     * FR-24: what Super Admins did to this charity, newest first.
     *
     * @return Collection<int, AdminAction>
     */
    #[Computed]
    public function history(): Collection
    {
        return AdminAction::query()->with('admin')->where('charity_id', $this->tenantId)
            ->latest('created_at')->latest('id')->limit(self::HISTORY_LIMIT)->get();
    }

    /**
     * FR-23 seen from the panel: the latest entries of the charity's own activity log (what its
     * team changed), read with the charity bound. Read only; the full log opens in the
     * read-only dashboard.
     *
     * @return Collection<int, Activity>
     */
    #[Computed]
    public function activity(): Collection
    {
        return app(TenantManager::class)->runAs($this->tenant, fn (): Collection => Activity::query()->with('user')
            ->latest('created_at')->latest('id')->limit(self::ACTIVITY_LIMIT)->get());
    }

    public function render(): View
    {
        return view('livewire.platform.charity-detail')->title($this->tenant->name);
    }
}

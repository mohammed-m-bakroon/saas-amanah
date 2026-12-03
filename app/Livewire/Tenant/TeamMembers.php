<?php

namespace App\Livewire\Tenant;

use App\Domain\Accounts\Actions\InviteMember;
use App\Domain\Accounts\Actions\RemoveMember;
use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Billing\Exceptions\PlanLimitReached;
use App\Domain\Billing\PlanLimits;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use App\Support\FieldNames;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * FR-04: members and pending invitations of the current charity.
 *
 * @property-read Tenant $tenant
 * @property-read Collection<int, User> $members
 * @property-read Collection<int, Invitation> $invitations
 */
#[Layout('components.layouts.dashboard')]
class TeamMembers extends Component
{
    /**
     * One row per person: "Add another member" appends a row.
     *
     * @var list<array{email: string, role: string}>
     */
    public array $invites = [];

    public ?string $status = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->authorize('manageTeam', $this->tenant);

        $this->invites = [$this->blankRow()];
    }

    #[AllowedWhenReadOnly]
    public function addRow(): void
    {
        if (count($this->invites) < $this->maxRows()) {
            $this->invites[] = $this->blankRow();
        }
    }

    #[AllowedWhenReadOnly]
    public function removeRow(int $index): void
    {
        unset($this->invites[$index]);
        $this->invites = array_values($this->invites) ?: [$this->blankRow()];

        // Row numbers shifted, so old errors would point at the wrong rows.
        $this->resetErrorBag();
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->tenant->users()->with('roles')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Invitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return Invitation::query()->whereNull('accepted_at')->latest()->get();
    }

    /**
     * Every row is validated first, with errors under the row that has them;
     * nothing is sent until all rows are valid.
     */
    public function invite(InviteMember $inviteMember, PlanLimits $limits): void
    {
        $this->authorize('manageTeam', $this->tenant);
        $this->reset('status', 'error');

        foreach ($this->invites as $index => $row) {
            $this->invites[$index]['email'] = Str::lower(trim($row['email']));
        }

        /** @var array{invites: list<array{email: string, role: string}>} $data */
        $data = $this->validate();

        // FR-09: the whole batch must fit in the plan, or nothing is sent.
        try {
            $limits->ensureCanInvite($this->tenant, array_column($data['invites'], 'email'));
        } catch (PlanLimitReached $exception) {
            $this->addError('invites', $exception->getMessage());

            return;
        }

        $sent = [];
        foreach ($data['invites'] as $row) {
            $sent[] = $inviteMember->handle($this->tenant, $this->user(), $row['email'], TenantRole::from($row['role']))->email;
            app(ActivityLog::class)->record(ActivityAction::MemberInvited, properties: ['email' => $row['email'], 'role' => $row['role']]);
        }

        $this->status = count($sent) === 1
            ? __('Invitation sent to :email.', ['email' => $sent[0]])
            : __('Invitations sent to :count people.', ['count' => count($sent)]);

        $this->invites = [$this->blankRow()];
        unset($this->invitations);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'invites' => ['required', 'array', 'min:1', 'max:'.$this->rowLimit()],
            'invites.*.email' => [...InviteMember::emailRules($this->tenant), 'distinct'],
            'invites.*.role' => InviteMember::roleRules($this->user(), $this->tenant),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'invites.*.email.email' => __('Not a valid email address.'),
            'invites.*.email.distinct' => __('This address is already in the list.'),
            'invites.max' => __('You can invite up to :max people at a time.', ['max' => $this->rowLimit()]),
        ];
    }

    public function rowLimit(): int
    {
        return (int) config('tenancy.invitation_batch_limit', 20);
    }

    /**
     * FR-09: people the plan still has room for (null = unlimited). Read fresh on every call,
     * because sending, cancelling and removing all change it within one request.
     */
    public function seatsLeft(): ?int
    {
        ['used' => $used, 'limit' => $limit] = app(PlanLimits::class)->teamUsage($this->tenant);

        return $limit === null ? null : max(0, $limit - $used);
    }

    /**
     * Invite rows the form offers: the batch limit, or fewer when the plan has fewer seats left.
     */
    public function maxRows(): int
    {
        $seats = $this->seatsLeft();

        return $seats === null ? $this->rowLimit() : max(1, min($this->rowLimit(), $seats));
    }

    /**
     * @return array{email: string, role: string}
     */
    private function blankRow(): array
    {
        return ['email' => '', 'role' => TenantRole::Accountant->value];
    }

    public function resend(int $invitationId, InviteMember $inviteMember, PlanLimits $limits): void
    {
        $this->authorize('manageTeam', $this->tenant);
        $this->reset('status', 'error');

        $invitation = Invitation::query()->whereNull('accepted_at')->findOrFail($invitationId);
        $this->authorize('inviteAs', [$this->tenant, $invitation->role]);

        // An expired invitation does not hold a seat, so sending it again needs one.
        try {
            $limits->ensureCanInvite($this->tenant, [$invitation->email]);
        } catch (PlanLimitReached $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $inviteMember->handle($this->tenant, $this->user(), $invitation->email, $invitation->role);

        $this->status = __('Invitation sent to :email.', ['email' => $invitation->email]);
        unset($this->invitations);
    }

    public function revoke(int $invitationId): void
    {
        $this->authorize('manageTeam', $this->tenant);

        Invitation::query()->whereNull('accepted_at')->findOrFail($invitationId)->delete();

        $this->status = __('Invitation cancelled.');
        unset($this->invitations);
    }

    public function remove(int $userId, RemoveMember $removeMember): void
    {
        /** @var User $member */
        $member = $this->tenant->users()->findOrFail($userId);
        $this->authorize('removeMember', [$this->tenant, $member]);

        $removeMember->handle($this->tenant, $member);

        $this->status = __(':name was removed from the team.', ['name' => $member->name]);
        unset($this->members);
    }

    public function roleOf(User $member): ?TenantRole
    {
        return TenantRole::tryFrom((string) $member->getRoleNames()->first());
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return FieldNames::for(['invites.*.email' => 'Email', 'invites.*.role' => 'Role']);
    }

    public function render(): View
    {
        return view('livewire.tenant.team-members', [
            'assignableRoles' => InviteMember::assignableRoles($this->user(), $this->tenant),
        ])->title(__('Team'));
    }

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }
}

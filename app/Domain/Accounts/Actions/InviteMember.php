<?php

namespace App\Domain\Accounts\Actions;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Accounts\Notifications\TeamInvitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * FR-04: invite people to the current charity by email, with a role.
 * Inviting an address that already has a pending invitation refreshes it
 * (new role, new expiry, new email) instead of creating a duplicate.
 */
final class InviteMember
{
    /**
     * Roles this user may hand out in this charity.
     *
     * @return list<TenantRole>
     */
    public static function assignableRoles(User $inviter, Tenant $tenant): array
    {
        return array_values(array_filter(
            TenantRole::cases(),
            fn (TenantRole $role) => Gate::forUser($inviter)->allows('inviteAs', [$tenant, $role]),
        ));
    }

    /**
     * @return list<mixed>
     */
    public static function roleRules(User $inviter, Tenant $tenant): array
    {
        return [
            'required',
            Rule::in(array_map(fn (TenantRole $role) => $role->value, self::assignableRoles($inviter, $tenant))),
        ];
    }

    /**
     * Rules for one address.
     *
     * @return list<mixed>
     */
    public static function emailRules(Tenant $tenant): array
    {
        return [
            'required', 'string', 'email', 'max:255',
            function (string $attribute, mixed $value, Closure $fail) use ($tenant): void {
                if ($tenant->users()->where('email', Str::lower(trim((string) $value)))->exists()) {
                    $fail(__('Already a member of your charity.'));
                }
            },
        ];
    }

    public function handle(Tenant $tenant, User $inviter, string $email, TenantRole $role): Invitation
    {
        $email = Str::lower(trim($email));

        $invitation = Invitation::query()
            ->whereNull('accepted_at')
            ->where('email', $email)
            ->first() ?? new Invitation(['email' => $email]);

        $invitation->fill([
            'role' => $role,
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays((int) config('tenancy.invitation_expires_days', 7)),
        ])->save();

        $this->send($invitation, $tenant, $inviter);

        return $invitation;
    }

    /**
     * Send (or re-send) the email, in the charity's language.
     */
    public function send(Invitation $invitation, Tenant $tenant, User $inviter): void
    {
        Notification::route('mail', $invitation->email)
            ->notify((new TeamInvitation($invitation, $tenant, $inviter))->locale($tenant->locale()));
    }
}

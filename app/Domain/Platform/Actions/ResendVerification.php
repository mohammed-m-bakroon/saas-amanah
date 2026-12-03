<?php

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * FR-24: a charity that never verified its email (FR-02) gets the verification email again,
 * sent to its Owners who have not verified. At most once per COOLDOWN_SECONDS per charity.
 */
final class ResendVerification
{
    public const COOLDOWN_SECONDS = 600;

    /**
     * @return int how many emails were sent
     */
    public function handle(Tenant $tenant, User $admin): int
    {
        if ($tenant->status !== TenantStatus::Pending) {
            throw new DomainException('Only charities waiting for email verification get the email again.');
        }

        if (! self::available($tenant)) {
            throw new DomainException('The verification email was resent a few minutes ago.');
        }

        $unverified = $tenant->owners()->reject(fn (User $owner): bool => $owner->hasVerifiedEmail());
        $unverified->each(fn (User $owner) => $owner->sendEmailVerificationNotification());

        RateLimiter::hit(self::key($tenant), self::COOLDOWN_SECONDS);
        AdminAction::record(AdminActionType::VerificationResent, $admin, $tenant, ['emails' => $unverified->count()]);

        return $unverified->count();
    }

    public static function available(Tenant $tenant): bool
    {
        return ! RateLimiter::tooManyAttempts(self::key($tenant), 1);
    }

    private static function key(Tenant $tenant): string
    {
        return 'platform:resend-verification:'.$tenant->id;
    }
}

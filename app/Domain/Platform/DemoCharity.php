<?php

namespace App\Domain\Platform;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The public demo charity built by `demo:seed`. Visitors open its dashboard from the login page
 * as its Owner, without a password, and can only look: ReadOnlyGuard refuses every change for the
 * demo charity, and its donation form takes no money.
 */
final class DemoCharity
{
    public const OWNER_EMAIL = 'demo-owner@example.com';

    public const ADMIN_EMAIL = 'demo-admin@example.com';

    public const ACCOUNTANT_EMAIL = 'demo-accountant@example.com';

    public static function subdomain(): string
    {
        return (string) config('tenancy.demo_subdomain');
    }

    /**
     * The demo charity, when it has been built and is open.
     */
    public static function find(): ?Tenant
    {
        return Tenant::query()
            ->where('subdomain', self::subdomain())
            ->where('status', TenantStatus::Active)
            ->first();
    }

    /**
     * Leaves the demo charity's rows out of a cross-charity query (platform numbers and lists).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function leaveOut(Builder $query, string $column = 'tenant_id'): Builder
    {
        return $query->whereNotIn($column, Tenant::query()->select('id')->where('subdomain', self::subdomain()));
    }

    /**
     * The account visitors use, only while it belongs to the demo charity.
     */
    public static function owner(Tenant $tenant): ?User
    {
        $user = User::query()->where('email', self::OWNER_EMAIL)->first();

        return $user?->isMemberOf($tenant) ? $user : null;
    }
}

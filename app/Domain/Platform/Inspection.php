<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Enums\AdminActionType;
use App\Domain\Platform\Models\AdminAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * FR-24: a Super Admin may open any charity's dashboard to help it, but only to look.
 *
 * Started from /admin and kept in the shared session for one charity at a time. While it is on,
 * EnsureTenantMember lets the Super Admin in, TenantPolicy shows them every page, and
 * ReadOnlyGuard refuses every Livewire action that could store something.
 */
final class Inspection
{
    public const SESSION_KEY = 'platform.inspecting_tenant_id';

    public function __construct(private readonly TenantManager $tenants) {}

    public function start(User $admin, Tenant $tenant): void
    {
        request()->session()->put(self::SESSION_KEY, $tenant->id);

        AdminAction::record(AdminActionType::DashboardViewed, $admin, $tenant);
        Log::notice('A Super Admin opened a charity dashboard (read-only).', ['admin_id' => $admin->id, 'tenant_id' => $tenant->id]);
    }

    /**
     * Ends the view; returns the charity that was being viewed, if any.
     */
    public function stop(): ?int
    {
        $tenantId = request()->session()->pull(self::SESSION_KEY);

        return is_numeric($tenantId) ? (int) $tenantId : null;
    }

    /**
     * Is this (or the signed-in) Super Admin viewing the bound charity right now?
     */
    public function active(?User $user = null): bool
    {
        $user ??= auth()->user();
        $tenantId = $this->tenants->id();

        return $tenantId !== null
            && $user instanceof User
            && $user->isSuperAdmin()
            && $this->inspectedTenantId() === $tenantId;
    }

    private function inspectedTenantId(): ?int
    {
        $request = request();
        if (! $request->hasSession()) {
            return null;
        }

        $tenantId = $request->session()->get(self::SESSION_KEY);

        return is_numeric($tenantId) ? (int) $tenantId : null;
    }
}

<?php

use App\Domain\Accounts\Enums\TenantRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Owner / Admin / Accountant as *global* roles (tenant_id = null): the role
     * definitions are shared, the assignment (model_has_roles.tenant_id) is per charity.
     */
    public function up(): void
    {
        $now = now();

        DB::table('roles')->insert(array_map(fn (TenantRole $role) => [
            'name' => $role->value,
            'guard_name' => 'web',
            'tenant_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ], TenantRole::cases()));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        DB::table('roles')->whereNull('tenant_id')
            ->whereIn('name', array_column(TenantRole::cases(), 'value'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

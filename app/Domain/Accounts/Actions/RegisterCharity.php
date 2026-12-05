<?php

namespace App\Domain\Accounts\Actions;

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * FR-01: a charity signs up with its name, subdomain and an owner account,
 * and starts its free trial (FR-07).
 * The tenant starts as `pending` and is activated when the owner verifies
 * their email (FR-02, see ActivateTenantsOnVerification).
 */
final class RegisterCharity
{
    /** One DNS label: lowercase letters, digits and inner hyphens. */
    public const SUBDOMAIN_PATTERN = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/';

    public function __construct(private readonly TenantManager $tenants) {}

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'charity_name' => ['required', 'string', 'max:120'],
            'subdomain' => [
                'required', 'string', 'min:3', 'max:63',
                'regex:'.self::SUBDOMAIN_PATTERN,
                Rule::notIn((array) config('tenancy.reserved_subdomains')),
                Rule::unique('tenants', 'subdomain'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @param  array{charity_name: string, subdomain: string, name: string, email: string, password: string}  $data
     */
    public function handle(array $data, string $locale): User
    {
        $user = DB::transaction(function () use ($data, $locale): User {
            $tenant = Tenant::create([
                'name' => $data['charity_name'],
                'subdomain' => $data['subdomain'],
                'status' => TenantStatus::Pending,
                'settings' => ['locale' => $locale],
                // FR-07: free trial, no card needed.
                'trial_ends_at' => now()->addDays((int) config('billing.trial_days')),
            ]);

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'locale' => $locale,
            ]);

            $user->tenants()->attach($tenant);
            $user->forgetMemberships();

            $this->tenants->runAs($tenant, function () use ($user): void {
                $user->assignRole(TenantRole::Owner->value);
            });

            return $user;
        });

        // Sends the verification email (MustVerifyEmail), in the user's locale.
        event(new Registered($user));

        return $user;
    }
}

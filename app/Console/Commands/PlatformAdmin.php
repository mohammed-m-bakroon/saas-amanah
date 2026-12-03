<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * FR-24: the only way to make someone a Super Admin (or take it back). The person signs up
 * normally first; nothing in the web app can grant this.
 */
class PlatformAdmin extends Command
{
    protected $signature = 'platform:admin {email : The account to change} {--revoke : Take Super Admin away}';

    protected $description = 'Give or take away Super Admin access to the platform panel';

    public function handle(): int
    {
        $user = User::query()->where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('No account with that email. Sign up first, then run this again.');

            return self::FAILURE;
        }

        $user->forceFill(['is_super_admin' => ! $this->option('revoke')])->save();

        $this->info($user->is_super_admin
            ? "{$user->email} is now a Super Admin."
            : "{$user->email} is no longer a Super Admin.");

        return self::SUCCESS;
    }
}

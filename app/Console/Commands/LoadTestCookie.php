<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * NFR-02 (Week 8): a logged-in session for the load-test Owner, so k6 can open dashboard pages
 * without driving the login form. The cookie is written to a private, git-ignored file and
 * never printed. Never in production.
 */
class LoadTestCookie extends Command
{
    public const FILE = 'loadtest/cookie.txt';

    protected $signature = 'loadtest:cookie';

    protected $description = 'Save a session cookie of the load-test Owner for k6 (never in production)';

    public function handle(Encrypter $encrypter): int
    {
        if (app()->isProduction()) {
            $this->error('Not in production.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', LoadTestSeed::OWNER_EMAIL)->first();
        if ($user === null) {
            $this->error('Run `sail artisan loadtest:seed` first.');

            return self::FAILURE;
        }

        // Log in exactly like the login form does: the session store saves the user id.
        $session = app('session.store');
        $session->start();
        Auth::guard('web')->login($user);
        $session->save();

        $name = (string) config('session.cookie');
        $value = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()).$session->getId(), false);

        Storage::disk('local')->put(self::FILE, $name.'='.$value);
        $this->info('Saved to storage/app/private/'.self::FILE.' (valid for '.config('session.lifetime').' minutes).');

        return self::SUCCESS;
    }
}

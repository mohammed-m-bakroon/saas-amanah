<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Support\FieldNames;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Login extends Component
{
    /** Failed attempts per email + IP address, per minute. */
    private const MAX_ATTEMPTS = 5;

    /** Failed attempts per IP address (any email), per 10 minutes. */
    public const MAX_ATTEMPTS_PER_IP = 20;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    public function login(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $email = Str::lower(trim($this->email));
        $key = Str::transliterate($email.'|'.request()->ip());
        // NFR-04: also cap failures per IP address, so one visitor cannot try many accounts.
        $ipKey = 'login-ip|'.request()->ip();

        foreach ([$key => self::MAX_ATTEMPTS, $ipKey => self::MAX_ATTEMPTS_PER_IP] as $limiterKey => $max) {
            if (RateLimiter::tooManyAttempts($limiterKey, $max)) {
                $seconds = RateLimiter::availableIn($limiterKey);

                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]),
                ]);
            }
        }

        if (! Auth::attempt(['email' => $email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($key);
            RateLimiter::hit($ipKey, 600);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        session()->regenerate();

        /** @var User $user */
        $user = Auth::user();

        $this->redirect((string) session()->pull('url.intended', $user->homeUrl()));
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return FieldNames::for(['email' => 'Email', 'password' => 'Password']);
    }

    public function render(): View
    {
        return view('livewire.auth.login')->title(__('Log in'));
    }
}

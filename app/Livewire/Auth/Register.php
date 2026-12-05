<?php

namespace App\Livewire\Auth;

use App\Domain\Accounts\Actions\RegisterCharity;
use App\Support\FieldNames;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * FR-01: charity registration form (central domain).
 */
class Register extends Component
{
    /** Charities one IP address can register per hour. */
    public const MAX_PER_HOUR = 5;

    public string $charity_name = '';

    public string $subdomain = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function updatedSubdomain(): void
    {
        $this->subdomain = Str::lower(trim($this->subdomain));

        $this->validateOnly('subdomain', RegisterCharity::rules());
    }

    public function register(RegisterCharity $registerCharity): void
    {
        $this->subdomain = Str::lower(trim($this->subdomain));
        $this->email = Str::lower(trim($this->email));

        // NFR-04: every sign-up creates a charity and sends an email, so one visitor gets a few per hour.
        $key = 'register|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                'email' => __('Too many charities were registered from your connection. Please try again in :minutes minutes.', [
                    'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
                ]),
            ]);
        }

        /** @var array{charity_name: string, subdomain: string, name: string, email: string, password: string} $data */
        $data = $this->validate(RegisterCharity::rules());

        $user = $registerCharity->handle($data, app()->getLocale());
        RateLimiter::hit($key, 3600);

        Auth::login($user);
        session()->regenerate();

        $this->redirectRoute('verification.notice');
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return FieldNames::for([
            'charity_name' => 'Charity name',
            'subdomain' => 'Site address',
            'name' => 'Your name',
            'email' => 'Email',
            'password' => 'Password',
        ]);
    }

    public function render(): View
    {
        return view('livewire.auth.register')->title(__('Register your charity'));
    }
}

<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Support\FieldNames;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * A supporter account (central domain): for people who fundraise for a charity, not for charity staff.
 * No charity is created. After the email is verified the supporter goes back to the page that sent them
 * here (the "Fundraise for this campaign" link stores it as the intended URL).
 */
class Join extends Component
{
    /** Accounts one IP address can create per hour. */
    public const MAX_PER_HOUR = 5;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function join(): void
    {
        $this->email = Str::lower(trim($this->email));

        // NFR-04: every sign-up sends an email.
        $key = 'join|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_HOUR)) {
            throw ValidationException::withMessages([
                'email' => __('Too many accounts were created from your connection. Please try again in :minutes minutes.', [
                    'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
                ]),
            ]);
        }

        /** @var array{name: string, email: string, password: string} $data */
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => $data['email'],
            'password' => $data['password'],
            'locale' => app()->getLocale(),
        ]);
        RateLimiter::hit($key, 3600);

        event(new Registered($user));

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
            'name' => 'Your name',
            'email' => 'Email',
            'password' => 'Password',
        ]);
    }

    public function render(): View
    {
        return view('livewire.auth.join')->title(__('Create a supporter account'));
    }
}

<?php

namespace App\Http\Controllers\Tenant;

use App\Domain\Accounts\Actions\AcceptInvitation;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Tenancy\TenantManager;
use App\Models\User;
use App\Support\FieldNames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/**
 * FR-04: the link from the invitation email (signed, on the charity subdomain).
 *
 * - No account yet: choose a name and password, then join.
 * - Account exists: log in first (we come back here afterwards), then join.
 * - Logged in as someone else: explain who the invitation is for.
 */
class InvitationController
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function show(Request $request, Invitation $invitation): Response
    {
        if ($unavailable = $this->unavailable($invitation)) {
            return $unavailable;
        }

        $user = $request->user();

        if ($user instanceof User) {
            return $invitation->isFor($user)
                ? response()->view('invitations.accept', $this->viewData($invitation, 'join'))
                : $this->wrongAccount($invitation);
        }

        if ($this->accountExists($invitation)) {
            return redirect()->guest(route('login'));
        }

        return response()->view('invitations.accept', $this->viewData($invitation, 'register'));
    }

    public function accept(Request $request, Invitation $invitation, AcceptInvitation $acceptInvitation): Response
    {
        if ($unavailable = $this->unavailable($invitation)) {
            return $unavailable;
        }

        $user = $request->user();

        if ($user instanceof User && ! $invitation->isFor($user)) {
            return $this->wrongAccount($invitation);
        }

        if (! $user instanceof User) {
            if ($this->accountExists($invitation)) {
                return redirect()->guest(route('login'));
            }

            $user = $this->createAccount($request, $invitation);
        }

        $acceptInvitation->handle($invitation, $user);

        return redirect()->route('tenant.dashboard')
            ->with('status', __('Welcome to :charity!', ['charity' => $this->tenants->current()?->name]));
    }

    private function createAccount(Request $request, Invitation $invitation): User
    {
        /** @var array{name: string, password: string} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], FieldNames::for(['name' => 'Your name', 'password' => 'Password']));

        $user = User::create([
            'name' => $data['name'],
            'email' => $invitation->email,
            'password' => $data['password'],
            'locale' => app()->getLocale(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return $user;
    }

    private function accountExists(Invitation $invitation): bool
    {
        return User::query()->where('email', $invitation->email)->exists();
    }

    private function unavailable(Invitation $invitation): ?Response
    {
        return $invitation->isPending()
            ? null
            : response()->view('invitations.unavailable', ['invitation' => $invitation], 410);
    }

    private function wrongAccount(Invitation $invitation): Response
    {
        return response()->view('invitations.wrong-account', ['invitation' => $invitation], 403);
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(Invitation $invitation, string $mode): array
    {
        return ['invitation' => $invitation, 'tenant' => $this->tenants->current(), 'mode' => $mode];
    }
}

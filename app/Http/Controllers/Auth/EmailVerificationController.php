<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * FR-02. Verifying fires `Verified`, which activates the user's pending charity.
 */
class EmailVerificationController
{
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $this->user($request);

        return $user->hasVerifiedEmail()
            ? redirect()->away($user->homeUrl())
            : view('auth.verify-email');
    }

    /**
     * Back to the page that asked for an account (e.g. "Fundraise for this campaign" on a charity site, stored
     * by the auth/verified middleware), otherwise home. url.intended is only ever written by the server.
     */
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->away((string) $request->session()->pull('url.intended', $this->user($request)->homeUrl()));
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->user($request);

        if ($user->hasVerifiedEmail()) {
            return redirect()->away($user->homeUrl());
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'verification-link-sent');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

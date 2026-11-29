<?php

/*
| FR-04: accepting an invitation from the emailed link.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner);

    $this->invitation = asTenant($this->tenant, fn () => Invitation::create([
        'email' => 'invitee@example.com',
        'role' => TenantRole::Accountant,
        'invited_by' => $this->owner->id,
        'expires_at' => now()->addDays(7),
    ]));

    $this->link = asTenant($this->tenant, fn () => $this->invitation->acceptUrl());
});

function expectMemberWithRole(User $user, Tenant $tenant, TenantRole $role): void
{
    expect($user->isMemberOf($tenant))->toBeTrue();
    asTenant($tenant, fn () => expect($user->fresh()->hasRole($role->value))->toBeTrue());
}

describe('someone without an account', function () {
    it('creates an account and joins the charity', function () {
        $this->get($this->link)
            ->assertOk()
            ->assertSee('Join Sawt Charity')
            ->assertSee('Create your account to accept the invitation.')
            ->assertSee('invitee@example.com');

        // Through the page's own form, like the browser (regression: inputs had no name).
        submitHtmlForm($this->link, [
            'name' => 'Ines Invitee',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertRedirect('http://sawt.amanah.test/dashboard');

        $user = User::where('email', 'invitee@example.com')->sole();

        expect($user->name)->toBe('Ines Invitee')
            ->and($user->hasVerifiedEmail())->toBeTrue()
            ->and($this->invitation->fresh()->isAccepted())->toBeTrue();
        expectMemberWithRole($user, $this->tenant, TenantRole::Accountant);
        $this->assertAuthenticatedAs($user);

        $this->get('http://sawt.amanah.test/dashboard')->assertOk()->assertSee('Welcome to Sawt Charity!');
    });

    it('shows errors under the fields and creates nothing when the form is invalid', function () {
        $this->from($this->link)->post($this->link, ['name' => '', 'password' => 'short'])
            ->assertRedirect($this->link)
            ->assertSessionHasErrors(['name', 'password']);

        expect(User::where('email', 'invitee@example.com')->exists())->toBeFalse()
            ->and($this->invitation->fresh()->isAccepted())->toBeFalse();
    });
});

describe('someone with an account', function () {
    it('is asked to log in first, then comes back to the invitation', function () {
        User::factory()->create(['email' => 'invitee@example.com']);

        $this->get($this->link)->assertRedirect('http://amanah.test/login');

        expect(session('url.intended'))->toBe($this->link);
    });

    it('joins with one click once logged in', function () {
        $user = User::factory()->unverified()->create(['email' => 'Invitee@Example.com']);

        $this->actingAs($user)->get($this->link)->assertOk()->assertDontSee('Create your account');
        $this->actingAs($user);
        submitHtmlForm($this->link, [])->assertRedirect('http://sawt.amanah.test/dashboard');

        expectMemberWithRole($user, $this->tenant, TenantRole::Accountant);
        expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('is told when they are logged in as someone else', function () {
        $other = User::factory()->create(['email' => 'other@example.com']);

        $this->actingAs($other)->get($this->link)
            ->assertForbidden()
            ->assertSee('This invitation is for invitee@example.com.');

        $this->actingAs($other)->post($this->link)->assertForbidden();

        expect($other->isMemberOf($this->tenant))->toBeFalse();
    });
});

describe('links that no longer work', function () {
    it('explains that an expired invitation needs a new one', function () {
        $this->travel(8)->days();

        $this->get($this->link)->assertStatus(410)->assertSee('This invitation has expired.');
        $this->post($this->link, ['name' => 'X', 'password' => 'secret-password', 'password_confirmation' => 'secret-password'])
            ->assertStatus(410);

        expect(User::where('email', 'invitee@example.com')->exists())->toBeFalse();
    });

    it('works again after the invitation is resent', function () {
        $this->travel(8)->days();
        $this->invitation->update(['expires_at' => now()->addDays(7)]);

        $this->get($this->link)->assertOk();
    });

    it('cannot be used twice', function () {
        $this->invitation->update(['accepted_at' => now()]);

        $this->get($this->link)->assertStatus(410)->assertSee('This invitation has already been used.');
    });

    it('returns 404 once the invitation is cancelled', function () {
        $this->invitation->delete();

        $this->get($this->link)->assertNotFound();
    });

    it('rejects a tampered link', function () {
        $this->get(str_replace('signature=', 'signature=x', $this->link))->assertForbidden();
    });

    it('rejects the link on another charity\'s subdomain', function () {
        Tenant::factory()->create(['subdomain' => 'fajr']);

        // fajr's tenant scope does not even find sawt's invitation (404); the
        // signature, which covers the host, would reject it next anyway.
        $this->get(str_replace('sawt.amanah.test', 'fajr.amanah.test', $this->link))->assertNotFound();
    });

    it('never finds another charity\'s invitation, even with a valid signature', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $foreign = asTenant($fajr, fn () => Invitation::create([
            'email' => 'theirs@example.com',
            'role' => TenantRole::Owner,
            'expires_at' => now()->addDay(),
        ]));

        // Correctly signed for sawt, but pointing at fajr's invitation id.
        $forged = URL::signedRoute('tenant.invitations.show', ['subdomain' => 'sawt', 'invitation' => $foreign->id]);

        $this->get($forged)->assertNotFound();
    });
});

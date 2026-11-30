<?php

/*
| FR-04: team page, invitations and member removal, with role policies.
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Accounts\Models\Invitation;
use App\Domain\Accounts\Notifications\TeamInvitation;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\TeamMembers;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;

beforeEach(function () {
    Notification::fake();

    $this->tenant = Tenant::factory()->create(['name' => 'Sawt Charity', 'subdomain' => 'sawt', 'settings' => ['locale' => 'en']]);
    $this->owner = addMember($this->tenant, TenantRole::Owner, ['name' => 'Olivia Owner']);
});

function teamPageAs(User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant(test()->tenant, TeamMembers::class);
}

describe('access', function () {
    it('opens for owners and admins', function (TenantRole $role) {
        $user = $role === TenantRole::Owner ? $this->owner : addMember($this->tenant, $role);

        $this->actingAs($user)->get('http://sawt.amanah.test/team')
            ->assertOk()
            ->assertSeeLivewire(TeamMembers::class)
            ->assertSee('Olivia Owner');
    })->with([TenantRole::Owner, TenantRole::Admin]);

    it('lists members and invitations in tables with role badges', function () {
        addMember($this->tenant, TenantRole::Accountant, ['name' => 'Adam Accountant']);
        asTenant($this->tenant, fn () => Invitation::create(['email' => 'late@example.com', 'role' => TenantRole::Admin, 'expires_at' => now()->subDay()]));

        $this->actingAs($this->owner)->get('http://sawt.amanah.test/team')
            ->assertSeeInOrder(['<table', 'Name', 'Role', 'Joined', 'Adam Accountant', 'Accountant', 'Olivia Owner', 'Owner'], false)
            ->assertSee('2 people have access to this dashboard.')
            ->assertSeeInOrder(['late@example.com', 'Admin', 'Expired', 'Resend']);
    });

    it('shows the error under the invite row that has it', function () {
        teamPageAs($this->owner)
            ->set('invites.0.email', 'not-an-email')
            ->call('invite')
            ->assertSeeHtml('aria-invalid="true"')
            ->assertSeeHtml('aria-describedby="invite-0-email-error"')
            ->assertSeeHtml('id="invite-0-email-error"');
    });

    it('is forbidden to accountants', function () {
        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))
            ->get('http://sawt.amanah.test/team')
            ->assertForbidden();
    });

    it('sends guests to the login page', function () {
        $this->get('http://sawt.amanah.test/team')->assertRedirect('http://amanah.test/login');
    });

    it('links to the team page from the dashboard for managers only', function () {
        $this->actingAs($this->owner)->get('http://sawt.amanah.test/dashboard')->assertSee('http://sawt.amanah.test/team');

        $this->actingAs(addMember($this->tenant, TenantRole::Accountant))
            ->get('http://sawt.amanah.test/dashboard')
            ->assertDontSee('http://sawt.amanah.test/team');
    });
});

describe('inviting', function () {
    it('starts with one empty row', function () {
        teamPageAs($this->owner)
            ->assertSet('invites', [['email' => '', 'role' => TenantRole::Accountant->value]])
            ->assertSee('Add another member');
    });

    it('invites one person with a role and emails them a signed link', function () {
        teamPageAs($this->owner)
            ->set('invites.0.email', 'New.Person@Example.com')
            ->set('invites.0.role', TenantRole::Admin->value)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSee('Invitation sent to new.person@example.com.')
            ->assertSet('invites', [['email' => '', 'role' => TenantRole::Accountant->value]]);

        $invitation = asTenant($this->tenant, fn () => Invitation::sole());

        expect($invitation->email)->toBe('new.person@example.com')
            ->and($invitation->role)->toBe(TenantRole::Admin)
            ->and($invitation->invited_by)->toBe($this->owner->id)
            ->and($invitation->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();

        Notification::assertSentOnDemand(TeamInvitation::class, function (TeamInvitation $mail, array $channels, AnonymousNotifiable $notifiable) {
            $message = $mail->toMail($notifiable);

            return $notifiable->routes['mail'] === 'new.person@example.com'
                && str_starts_with($message->actionUrl, 'http://sawt.amanah.test/invitations/')
                && str_contains($message->actionUrl, 'signature=')
                && str_contains($message->subject, 'Sawt Charity');
        });
    });

    it('adds a row per person, each with its own role', function () {
        teamPageAs($this->owner)
            ->call('addRow')
            ->call('addRow')
            ->assertCount('invites', 3)
            ->set('invites.0.email', 'ahmed@example.com')
            ->set('invites.0.role', TenantRole::Admin->value)
            ->set('invites.1.email', 'sara@example.com')
            ->set('invites.1.role', TenantRole::Accountant->value)
            ->set('invites.2.email', 'omar@example.com')
            ->set('invites.2.role', TenantRole::Owner->value)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSee('Invitations sent to 3 people.')
            ->assertCount('invites', 1);

        asTenant($this->tenant, fn () => expect(
            Invitation::orderBy('email')->get()->mapWithKeys(fn (Invitation $i) => [$i->email => $i->role])->all()
        )->toBe([
            'ahmed@example.com' => TenantRole::Admin,
            'omar@example.com' => TenantRole::Owner,
            'sara@example.com' => TenantRole::Accountant,
        ]));

        Notification::assertSentOnDemandTimes(TeamInvitation::class, 3);
    });

    it('removes a row, keeping the others', function () {
        teamPageAs($this->owner)
            ->call('addRow')->call('addRow')
            ->set('invites.0.email', 'a@example.com')
            ->set('invites.1.email', 'b@example.com')
            ->set('invites.2.email', 'c@example.com')
            ->call('removeRow', 1)
            ->assertSet('invites', [
                ['email' => 'a@example.com', 'role' => TenantRole::Accountant->value],
                ['email' => 'c@example.com', 'role' => TenantRole::Accountant->value],
            ]);
    });

    it('always keeps at least one row', function () {
        teamPageAs($this->owner)->call('removeRow', 0)->assertCount('invites', 1);
    });

    it('stops adding rows at the limit', function () {
        config(['tenancy.invitation_batch_limit' => 2]);

        teamPageAs($this->owner)
            ->call('addRow')->call('addRow')->call('addRow')
            ->assertCount('invites', 2)
            ->assertDontSee('Add another member')
            ->assertSee('You can invite up to 2 people at a time.');
    });

    it('shows each problem under its own row and sends nothing until all rows are valid', function () {
        addMember($this->tenant, TenantRole::Admin, ['email' => 'member@example.com']);

        $page = teamPageAs($this->owner)
            ->call('addRow')->call('addRow')->call('addRow')
            ->set('invites.0.email', 'good@example.com')
            ->set('invites.1.email', 'broken@')
            ->set('invites.2.email', 'Member@Example.com')
            ->set('invites.3.email', '')
            ->call('invite')
            ->assertHasErrors([
                'invites.1.email' => 'email',
                'invites.3.email' => 'required',
            ])
            ->assertHasNoErrors('invites.0.email')
            ->assertSee('Not a valid email address.')
            ->assertSee('Already a member of your charity.')
            ->assertSee('The email field is required.')
            ->assertSeeHtml('aria-describedby="invite-1-email-error"');

        expect($page->errors()->has('invites.2.email'))->toBeTrue();
        Notification::assertNothingSent();
    });

    it('flags the same address typed in two rows', function () {
        teamPageAs($this->owner)
            ->call('addRow')
            ->set('invites.0.email', 'ahmed@example.com')
            ->set('invites.1.email', 'AHMED@example.com')
            ->call('invite')
            ->assertHasErrors(['invites.1.email' => 'distinct'])
            ->assertSee('This address is already in the list.');

        Notification::assertNothingSent();
    });

    it('sends the invitation in the charity\'s language', function () {
        $this->tenant->mergeSettings(['locale' => 'ar']);

        teamPageAs($this->owner)->set('invites.0.email', 'new@example.com')->call('invite');

        Notification::assertSentOnDemand(TeamInvitation::class, fn ($mail, $channels, $notifiable, $locale) => $locale === 'ar');
    });

    it('refreshes a pending invitation instead of duplicating it', function () {
        teamPageAs($this->owner)
            ->set('invites.0.email', 'new@example.com')->set('invites.0.role', TenantRole::Accountant->value)->call('invite')
            ->set('invites.0.email', 'new@example.com')->set('invites.0.role', TenantRole::Admin->value)->call('invite');

        asTenant($this->tenant, function () {
            expect(Invitation::count())->toBe(1)
                ->and(Invitation::sole()->role)->toBe(TenantRole::Admin);
        });

        Notification::assertSentOnDemandTimes(TeamInvitation::class, 2);
    });

    it('does not let admins invite owners', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);

        teamPageAs($admin)
            ->assertDontSeeHtml('value="owner"')
            ->set('invites.0.email', 'boss@example.com')
            ->set('invites.0.role', TenantRole::Owner->value)
            ->call('invite')
            ->assertHasErrors('invites.0.role');

        Notification::assertNothingSent();
    });

    it('explains problems in Arabic', function () {
        app()->setLocale('ar');

        teamPageAs($this->owner)
            ->set('invites.0.email', 'broken@')
            ->call('invite')
            ->assertSee('عنوان بريد إلكتروني غير صحيح.');
    });

    it('works through the real Livewire endpoint', function () {
        $this->actingAs($this->owner);
        $snapshot = livewireSnapshot('http://sawt.amanah.test/team');

        $withTwoRows = livewireResult(livewireUpdate('http://sawt.amanah.test', $snapshot, 'addRow')->assertOk());

        livewireUpdate('http://sawt.amanah.test', $withTwoRows['snapshot'], 'invite', [
            'invites.0.email' => 'one@example.com',
            'invites.1.email' => 'two@example.com',
            'invites.1.role' => TenantRole::Admin->value,
        ])->assertOk();

        asTenant($this->tenant, fn () => expect(Invitation::orderBy('email')->pluck('email')->all())
            ->toBe(['one@example.com', 'two@example.com']));
    });
});

describe('pending invitations', function () {
    beforeEach(function () {
        $this->invitation = asTenant($this->tenant, fn () => Invitation::create([
            'email' => 'pending@example.com',
            'role' => TenantRole::Accountant,
            'invited_by' => $this->owner->id,
            'expires_at' => now()->addDays(2),
        ]));
    });

    it('lists them', function () {
        teamPageAs($this->owner)->assertSee('pending@example.com');
    });

    it('resends one with a fresh expiry', function () {
        teamPageAs($this->owner)->call('resend', $this->invitation->id)->assertSee('Invitation sent to pending@example.com.');

        expect($this->invitation->fresh()->expires_at->isSameDay(now()->addDays(7)))->toBeTrue();
        Notification::assertSentOnDemandTimes(TeamInvitation::class, 1);
    });

    it('cancels one', function () {
        teamPageAs($this->owner)->call('revoke', $this->invitation->id)->assertSee('Invitation cancelled.');

        expect(Invitation::withoutTenancy()->whereKey($this->invitation->id)->exists())->toBeFalse();
    });

    it('cannot touch another charity\'s invitation', function () {
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $foreign = asTenant($fajr, fn () => Invitation::create([
            'email' => 'theirs@example.com',
            'role' => TenantRole::Accountant,
            'expires_at' => now()->addDay(),
        ]));

        expect(fn () => teamPageAs($this->owner)->call('revoke', $foreign->id))->toThrow(ModelNotFoundException::class);
        expect(Invitation::withoutTenancy()->whereKey($foreign->id)->exists())->toBeTrue();
    });
});

describe('removing members', function () {
    it('lets an owner remove a member from this charity only', function () {
        $accountant = addMember($this->tenant, TenantRole::Accountant, ['name' => 'Adam Accountant']);
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);
        $accountant->tenants()->attach($fajr);
        asTenant($fajr, fn () => $accountant->assignRole(TenantRole::Admin->value));

        teamPageAs($this->owner)->call('remove', $accountant->id)->assertSee('Adam Accountant was removed from the team.');

        expect($accountant->isMemberOf($this->tenant))->toBeFalse()
            ->and($accountant->isMemberOf($fajr))->toBeTrue();

        asTenant($this->tenant, fn () => expect($accountant->fresh()->getRoleNames()->all())->toBe([]));
        asTenant($fajr, fn () => expect($accountant->fresh()->hasRole(TenantRole::Admin->value))->toBeTrue());
    });

    it('lets an admin remove an accountant', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);
        $accountant = addMember($this->tenant, TenantRole::Accountant);

        teamPageAs($admin)->call('remove', $accountant->id)->assertHasNoErrors();

        expect($accountant->isMemberOf($this->tenant))->toBeFalse();
    });

    it('does not let an admin remove an owner', function () {
        $admin = addMember($this->tenant, TenantRole::Admin);

        teamPageAs($admin)->call('remove', $this->owner->id)->assertForbidden();

        expect($this->owner->isMemberOf($this->tenant))->toBeTrue();
    });

    it('does not let anyone remove themselves', function () {
        teamPageAs($this->owner)->call('remove', $this->owner->id)->assertForbidden();

        expect($this->owner->isMemberOf($this->tenant))->toBeTrue();
    });

    it('lets an owner remove another owner while one remains', function () {
        $coOwner = addMember($this->tenant, TenantRole::Owner);

        teamPageAs($this->owner)->call('remove', $coOwner->id)->assertHasNoErrors();

        expect($coOwner->isMemberOf($this->tenant))->toBeFalse();
    });

    it('cannot remove someone who is not in this charity', function () {
        $stranger = User::factory()->create();

        expect(fn () => teamPageAs($this->owner)->call('remove', $stranger->id))->toThrow(ModelNotFoundException::class);
    });
});

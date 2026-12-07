<?php

/*
| FR-03: onboarding wizard (logo, brand colors, currency, default language).
*/

use App\Domain\Accounts\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Livewire\Tenant\OnboardingWizard;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;

/**
 * @return array{0: Tenant, 1: User}
 */
function charityWith(TenantRole $role = TenantRole::Owner): array
{
    $tenant = Tenant::factory()->notOnboarded()->create([
        'subdomain' => 'sawt',
        'settings' => ['locale' => 'en'],
    ]);

    $user = User::factory()->create(['locale' => 'en']);
    $user->tenants()->attach($tenant);
    asTenant($tenant, fn () => $user->assignRole($role->value));

    return [$tenant, $user];
}

function fakeLogo(): UploadedFile
{
    return UploadedFile::fake()->image('logo.png', 200, 200);
}

/**
 * Open the wizard as the given member, inside their charity.
 */
function wizardFor(Tenant $tenant, User $user): Testable
{
    test()->actingAs($user);

    return livewireAsTenant($tenant, OnboardingWizard::class);
}

beforeEach(fn () => Storage::fake(Tenant::LOGO_DISK));

describe('access', function () {
    it('sends an owner who has not finished onboarding from the dashboard to the wizard', function () {
        [, $owner] = charityWith();

        $this->actingAs($owner)->get('http://sawt.amanah.test/dashboard')
            ->assertRedirect('http://sawt.amanah.test/onboarding');

        $this->get('http://sawt.amanah.test/onboarding')
            ->assertOk()
            ->assertSeeLivewire(OnboardingWizard::class);
    });

    it('lets an admin run the wizard', function () {
        [, $admin] = charityWith(TenantRole::Admin);

        $this->actingAs($admin)->get('http://sawt.amanah.test/onboarding')->assertOk();
    });

    it('forbids accountants, but still shows them the dashboard', function () {
        [, $accountant] = charityWith(TenantRole::Accountant);

        $this->actingAs($accountant)->get('http://sawt.amanah.test/onboarding')->assertForbidden();
        $this->actingAs($accountant)->get('http://sawt.amanah.test/dashboard')->assertOk();
    });

    it('forbids members of other charities', function () {
        charityWith();
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get('http://sawt.amanah.test/onboarding')->assertForbidden();
    });

    it('sends guests to the login page', function () {
        charityWith();

        $this->get('http://sawt.amanah.test/onboarding')->assertRedirect('http://amanah.test/login');
    });

    it('never authorizes settings of a charity other than the bound one', function () {
        [$sawt, $owner] = charityWith();
        $fajr = Tenant::factory()->create(['subdomain' => 'fajr']);

        actingAsTenant($fajr);

        expect(Gate::forUser($owner)->allows('updateSettings', $sawt))->toBeFalse();
    });
});

describe('steps', function () {
    it('walks through all three steps and saves everything', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->assertSet('step', 1)
            ->set('logo', UploadedFile::fake()->image('logo.png', 200, 200))
            ->call('next')->assertHasNoErrors()->assertSet('step', 2)
            ->set('currency', 'KWD')
            ->call('next')->assertHasNoErrors()->assertSet('step', 3)
            ->set('locale', 'ar')
            ->call('next')->assertHasNoErrors()
            ->assertRedirect('http://sawt.amanah.test/dashboard');

        $tenant->refresh();

        expect($tenant->isOnboarded())->toBeTrue()
            ->and($tenant->currency())->toBe('KWD')
            ->and($tenant->locale())->toBe('ar')
            ->and($tenant->logoPath())->toStartWith('tenants/'.$tenant->id.'/');

        Storage::disk(Tenant::LOGO_DISK)->assertExists($tenant->logoPath());
    });

    it('starts from the charity\'s current settings', function () {
        [$tenant, $owner] = charityWith();
        $tenant->mergeSettings(['currency' => 'SAR', 'locale' => 'ar']);

        wizardFor($tenant, $owner)
            ->assertSet('currency', 'SAR')
            ->assertSet('locale', 'ar');
    });

    it('goes back one step, never below the first', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->set('logo', fakeLogo())
            ->call('next')->assertSet('step', 2)
            ->call('back')->assertSet('step', 1)
            ->call('back')->assertSet('step', 1);
    });

    it('does not let the browser jump to another step', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)->set('step', 4);
    })->throws(CannotUpdateLockedPropertyException::class);

    it('keeps the first completion date when the wizard is reused as settings', function () {
        [$tenant, $owner] = charityWith();
        $tenant->update(['onboarded_at' => now()->subMonth()]);
        $tenant->mergeSettings(['logo_path' => 'tenants/'.$tenant->id.'/logo.png']);
        $before = $tenant->fresh()->onboarded_at;

        $wizard = wizardFor($tenant, $owner);
        foreach (range(1, 4) as $step) {
            $wizard->call('next');
        }

        expect($tenant->fresh()->onboarded_at->equalTo($before))->toBeTrue();
    });
});

describe('logo', function () {
    it('requires a logo when the charity has none, and says so under the field', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->call('next')
            ->assertHasErrors(['logo' => 'required'])
            ->assertSet('step', 1)
            ->assertSee('The logo field is required.')
            ->assertSeeHtml('aria-invalid="true" aria-describedby="logo-error"');
    });

    it('shows the required error in Arabic', function () {
        [$tenant, $owner] = charityWith();
        app()->setLocale('ar');

        wizardFor($tenant, $owner)->call('next')->assertSee('حقل الشعار مطلوب.');
    });

    it('keeps the current logo when no new file is chosen', function () {
        [$tenant, $owner] = charityWith();
        $tenant->mergeSettings(['logo_path' => 'tenants/'.$tenant->id.'/logo.png']);

        wizardFor($tenant, $owner)->call('next')->assertHasNoErrors()->assertSet('step', 2);

        expect($tenant->fresh()->logoPath())->toBe('tenants/'.$tenant->id.'/logo.png');
    });

    it('shows a wrong file\'s error as soon as it is chosen', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->set('logo', UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'))
            ->assertHasErrors('logo')
            ->assertSet('step', 1);
    });

    it('refuses files that are not PNG, JPG or WebP', function (UploadedFile $file) {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)->set('logo', $file)->call('next')->assertHasErrors('logo')->assertSet('step', 1);

        expect($tenant->fresh()->logoPath())->toBeNull();
    })->with([
        'svg (can carry scripts)' => fn () => UploadedFile::fake()->create('logo.svg', 4, 'image/svg+xml'),
        'gif' => fn () => UploadedFile::fake()->image('logo.gif'),
        'pdf' => fn () => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf'),
    ]);

    it('refuses logos over 2 MB', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->set('logo', UploadedFile::fake()->image('logo.png')->size(2049))
            ->call('next')
            ->assertHasErrors(['logo' => 'max']);
    });

    it('deletes the old file when the logo is replaced', function () {
        [$tenant, $owner] = charityWith();
        Storage::disk(Tenant::LOGO_DISK)->put('tenants/'.$tenant->id.'/old.png', 'old');
        $tenant->mergeSettings(['logo_path' => 'tenants/'.$tenant->id.'/old.png']);

        wizardFor($tenant, $owner)->set('logo', UploadedFile::fake()->image('new.png'))->call('next');

        Storage::disk(Tenant::LOGO_DISK)->assertMissing('tenants/'.$tenant->id.'/old.png');
        Storage::disk(Tenant::LOGO_DISK)->assertExists($tenant->fresh()->logoPath());
    });

    it('removes the logo', function () {
        [$tenant, $owner] = charityWith();
        Storage::disk(Tenant::LOGO_DISK)->put('tenants/'.$tenant->id.'/old.png', 'old');
        $tenant->mergeSettings(['logo_path' => 'tenants/'.$tenant->id.'/old.png']);

        wizardFor($tenant, $owner)->call('removeLogo');

        Storage::disk(Tenant::LOGO_DISK)->assertMissing('tenants/'.$tenant->id.'/old.png');
        expect($tenant->fresh()->logoPath())->toBeNull();
    });
});

describe('validation', function () {
    it('accepts only supported currencies', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->set('logo', fakeLogo())->call('next')
            ->set('currency', 'XYZ')
            ->call('next')
            ->assertHasErrors('currency');
    });

    it('accepts only supported languages', function () {
        [$tenant, $owner] = charityWith();

        wizardFor($tenant, $owner)
            ->set('logo', fakeLogo())->call('next')->call('next')
            ->set('locale', 'fr')
            ->call('next')
            ->assertHasErrors('locale');

        expect($tenant->fresh()->isOnboarded())->toBeFalse();
    });
});

describe('branding', function () {
    it('shows the charity\'s logo on its site', function () {
        $tenant = Tenant::factory()->create(['subdomain' => 'sawt', 'settings' => ['logo_path' => 'tenants/1/logo.png']]);

        $this->get('http://sawt.amanah.test/')->assertSee($tenant->logoUrl(), false);
    });

    it('falls back to the default currency when none is set', function () {
        expect(Tenant::factory()->make(['settings' => []])->currency())->toBe('USD');
    });
});

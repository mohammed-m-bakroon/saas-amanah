<?php

namespace App\Livewire\Tenant;

use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Support\FieldNames;
use App\Support\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use LogicException;
use RuntimeException;

/**
 * FR-03: logo, brand colors, currency, default language.
 * Every step is saved when the user moves on, so nothing is lost on refresh.
 * Re-opening the wizard later works as a settings page.
 *
 * @property-read Tenant $tenant
 */
#[Layout('components.layouts.dashboard')]
class OnboardingWizard extends Component
{
    use WithFileUploads;

    public const STEPS = ['logo', 'colors', 'currency', 'locale'];

    #[Locked]
    public int $step = 1;

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public string $primary_color = '';

    public string $secondary_color = '';

    public string $currency = '';

    public string $locale = '';

    public function mount(): void
    {
        $tenant = $this->tenant;
        $this->authorize('updateSettings', $tenant);

        $this->primary_color = $tenant->primaryColor();
        $this->secondary_color = $tenant->secondaryColor();
        $this->currency = $tenant->currency();
        $this->locale = $tenant->locale();
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    public function next(): void
    {
        $tenant = $this->tenant;
        $this->authorize('updateSettings', $tenant);

        $this->saveStep($tenant);
        app(ActivityLog::class)->record(ActivityAction::BrandingUpdated);

        if ($this->step < count(self::STEPS)) {
            $this->step++;

            return;
        }

        if (! $tenant->isOnboarded()) {
            $tenant->update(['onboarded_at' => now()]);
        }

        session()->flash('status', __('Your charity is ready.'));
        $this->redirect($tenant->url('dashboard'));
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    public function removeLogo(): void
    {
        $tenant = $this->tenant;
        $this->authorize('updateSettings', $tenant);

        $this->deleteLogoFile($tenant);
        $tenant->mergeSettings(['logo_path' => null]);
        $this->logo = null;
    }

    public function currentStep(): string
    {
        return self::STEPS[$this->step - 1];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return FieldNames::for([
            'logo' => 'Logo',
            'primary_color' => 'Main color',
            'secondary_color' => 'Accent color',
            'currency' => 'Currency',
            'locale' => 'Default language',
        ]);
    }

    public function render(): View
    {
        return view('livewire.tenant.onboarding-wizard', [
            'currencies' => array_keys((array) config('tenancy.currencies')),
            'locales' => Locale::supported(),
        ])->title(__('Set up your charity'));
    }

    /**
     * Rules for every field. The logo is required until the charity has one;
     * after that "Next" without a new file keeps the current logo.
     * SVG is refused on purpose (it can carry scripts).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logo' => [$this->tenant->logoPath() === null ? 'required' : 'nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'primary_color' => ['required', 'regex:'.Tenant::HEX_COLOR],
            'secondary_color' => ['required', 'regex:'.Tenant::HEX_COLOR],
            'currency' => ['required', Rule::in(array_keys((array) config('tenancy.currencies')))],
            'locale' => ['required', Rule::in(array_keys(Locale::supported()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $colorFormat = __('Use a color code like #047857.');

        return [
            'primary_color.regex' => $colorFormat,
            'secondary_color.regex' => $colorFormat,
        ];
    }

    /**
     * Show a field's error as soon as it changes (a wrong file, a bad color),
     * not only when "Next" is pressed.
     */
    public function updated(string $property): void
    {
        if (array_key_exists($property, $this->rules())) {
            $this->validateOnly($property);
        }
    }

    /**
     * @return list<string>
     */
    private function fieldsOf(string $step): array
    {
        return match ($step) {
            'logo' => ['logo'],
            'colors' => ['primary_color', 'secondary_color'],
            'currency' => ['currency'],
            'locale' => ['locale'],
            default => throw new LogicException('Unknown onboarding step.'),
        };
    }

    private function saveStep(Tenant $tenant): void
    {
        $step = $this->currentStep();
        $validated = $this->validate(array_intersect_key($this->rules(), array_flip($this->fieldsOf($step))));

        if ($step === 'logo') {
            $this->saveLogo($tenant);

            return;
        }

        $tenant->mergeSettings($validated);
    }

    private function saveLogo(Tenant $tenant): void
    {
        if ($this->logo === null) {
            return;
        }

        $path = $this->logo->store('tenants/'.$tenant->id, Tenant::LOGO_DISK)
            ?: throw new RuntimeException('Could not store the logo.');

        $this->deleteLogoFile($tenant);
        $tenant->mergeSettings(['logo_path' => $path]);
        $this->logo = null;
    }

    private function deleteLogoFile(Tenant $tenant): void
    {
        if ($tenant->logoPath() !== null) {
            Storage::disk(Tenant::LOGO_DISK)->delete($tenant->logoPath());
        }
    }
}

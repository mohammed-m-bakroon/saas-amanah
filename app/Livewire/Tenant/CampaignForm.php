<?php

namespace App\Livewire\Tenant;

use App\Domain\Billing\PlanLimits;
use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Support\FieldNames;
use App\Support\Locale;
use App\Support\Money;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * FR-11: create or edit a campaign. Title and description are required in
 * every supported language. Completed and archived campaigns cannot be edited.
 *
 * @property-read Tenant $tenant
 * @property-read Campaign|null $campaign
 */
#[Layout('components.layouts.dashboard')]
class CampaignForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?int $campaignId = null;

    /** @var array<string, string> locale => title */
    public array $title = [];

    /** @var array<string, string> locale => description */
    public array $description = [];

    /** Major units as typed, e.g. "1500.5". */
    public string $goal = '';

    /** Y-m-d or empty. */
    public string $ends_at = '';

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    #[Locked]
    public string $currency = '';

    /** Peer-to-peer: supporters may start their own pages. Saved only while the plan includes it. */
    public bool $fundraising_enabled = false;

    /** Peer-to-peer: new supporter pages wait for approval. */
    public bool $fundraisers_need_approval = true;

    public function mount(?Campaign $campaign = null): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        foreach (array_keys(Locale::supported()) as $locale) {
            $this->title[$locale] = '';
            $this->description[$locale] = '';
        }

        if ($campaign === null || ! $campaign->exists) {
            $this->currency = $this->tenant->currency();

            return;
        }

        abort_unless($campaign->status->isEditable(), 403);

        $this->campaignId = $campaign->id;
        $this->currency = $campaign->currency;
        $this->goal = Money::toInput($campaign->goal_amount, $campaign->currency);
        $this->ends_at = $campaign->ends_at?->format('Y-m-d') ?? '';
        $this->fundraising_enabled = $campaign->fundraising_enabled;
        $this->fundraisers_need_approval = $campaign->fundraisers_need_approval;
        foreach (array_keys(Locale::supported()) as $locale) {
            $this->title[$locale] = (string) $campaign->getTranslation('title', $locale, false);
            $this->description[$locale] = (string) $campaign->getTranslation('description', $locale, false);
        }
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    #[Computed]
    public function campaign(): ?Campaign
    {
        return $this->campaignId === null ? null : Campaign::query()->findOrFail($this->campaignId);
    }

    public function save(): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        $campaign = $this->campaign ?? new Campaign(['currency' => $this->currency]);
        abort_unless($campaign->status->isEditable(), 403);

        $this->goal = Money::normalize($this->goal);
        $this->validate();

        $campaign->fill([
            'title' => $this->title,
            'description' => $this->description,
            'goal_amount' => Money::toMinor($this->goal, $this->currency),
            'ends_at' => $this->ends_at === '' ? null : $this->ends_at.' 23:59:59',
        ]);

        // Without the plan feature the switches are not shown, so the stored choice stays as it was.
        if (app(PlanLimits::class)->allowsFundraising($this->tenant)) {
            $campaign->fill([
                'fundraising_enabled' => $this->fundraising_enabled,
                'fundraisers_need_approval' => $this->fundraisers_need_approval,
            ]);
        }

        if ($this->image !== null) {
            $oldImage = $campaign->image_path;
            $campaign->image_path = $this->image->store('tenants/'.$this->tenant->id.'/campaigns', Campaign::IMAGE_DISK)
                ?: throw new RuntimeException('Could not store the campaign image.');
        }

        $created = ! $campaign->exists;
        $campaign->save();
        app(ActivityLog::class)->record($created ? ActivityAction::CampaignCreated : ActivityAction::CampaignUpdated, $campaign,
            ['title' => $campaign->getTranslations('title')]);

        if (isset($oldImage)) {
            Storage::disk(Campaign::IMAGE_DISK)->delete($oldImage);
        }

        session()->flash('status', $this->campaignId === null ? __('The campaign was created as a draft.') : __('The campaign was saved.'));
        $this->redirect($this->tenant->url('campaigns'));
    }

    public function removeImage(): void
    {
        $this->authorize('manageCampaigns', $this->tenant);

        $campaign = $this->campaign;
        if ($campaign?->image_path === null || ! $campaign->status->isEditable()) {
            return;
        }

        Storage::disk(Campaign::IMAGE_DISK)->delete($campaign->image_path);
        $campaign->image_path = null;
        $campaign->save();
        unset($this->campaign);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'array'],
            'title.*' => ['required', 'string', 'max:150'],
            'description' => ['required', 'array'],
            'description.*' => ['required', 'string', 'max:5000'],
            'goal' => ['required', 'string', 'regex:'.Money::pattern($this->currency), $this->greaterThanZero()],
            'ends_at' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
            'fundraising_enabled' => ['boolean'],
            'fundraisers_need_approval' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $digits = Money::digits($this->currency);

        return [
            'goal.regex' => $digits > 0
                ? __('Enter an amount like 1500 or 1500.50 (up to :digits decimals).', ['digits' => $digits])
                : __('Enter a whole amount like 1500.'),
            'ends_at.after' => __('The end date must be in the future.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        $labels = ['goal' => 'Goal', 'ends_at' => 'End date', 'image' => 'Image'];
        foreach (Locale::supported() as $locale => $nativeName) {
            $labels["title.$locale"] = 'Title';
            $labels["description.$locale"] = 'Description';
        }

        $attributes = FieldNames::for($labels);
        foreach (Locale::supported() as $locale => $nativeName) {
            $attributes["title.$locale"] .= " ($nativeName)";
            $attributes["description.$locale"] .= " ($nativeName)";
        }

        return $attributes;
    }

    /**
     * Show an image error as soon as a wrong file is picked, not only on save.
     */
    public function updatedImage(): void
    {
        $this->validateOnly('image');
    }

    public function render(): View
    {
        return view('livewire.tenant.campaign-form', [
            'locales' => Locale::supported(),
            'fundraisingInPlan' => app(PlanLimits::class)->allowsFundraising($this->tenant),
        ])->title($this->campaignId === null ? __('New campaign') : __('Edit campaign'));
    }

    private function greaterThanZero(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match(Money::pattern($this->currency), $value) === 1 && Money::toMinor($value, $this->currency) <= 0) {
                $fail(__('The goal must be more than zero.'));
            }
        };
    }
}

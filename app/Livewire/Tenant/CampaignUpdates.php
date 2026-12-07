<?php

namespace App\Livewire\Tenant;

use App\Domain\Campaigns\Models\Campaign;
use App\Domain\Campaigns\Models\CampaignUpdate;
use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantManager;
use App\Support\FieldNames;
use App\Support\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * Post news on a public campaign (published or completed) and remove it again. Shown on the campaign
 * page, newest first. Owners and Admins (manageCampaigns). A title and a text are needed in at least
 * one language; the page falls back to it for visitors reading the other language.
 *
 * @property-read Tenant $tenant
 * @property-read Campaign $campaign
 * @property-read Collection<int, CampaignUpdate> $updates
 */
#[Layout('components.layouts.dashboard')]
class CampaignUpdates extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $campaignId;

    /** @var array<string, string> */
    public array $title = [];

    /** @var array<string, string> */
    public array $body = [];

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public ?string $status = null;

    public function mount(Campaign $campaign): void
    {
        $this->authorize('manageCampaigns', $this->tenant);
        abort_unless($campaign->isPublic(), 404);

        $this->campaignId = $campaign->id;
        $this->resetForm();
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    #[Computed]
    public function campaign(): Campaign
    {
        return Campaign::query()->findOrFail($this->campaignId);
    }

    /**
     * @return Collection<int, CampaignUpdate>
     */
    #[Computed]
    public function updates(): Collection
    {
        return CampaignUpdate::query()->where('campaign_id', $this->campaignId)->with('user')->latest()->latest('id')->get();
    }

    public function post(): void
    {
        $this->authorize('manageCampaigns', $this->tenant);
        abort_unless($this->campaign->isPublic(), 404);
        $this->reset('status');

        $this->title = array_map(fn (mixed $value): string => trim((string) $value), $this->title);
        $this->body = array_map(fn (mixed $value): string => trim((string) $value), $this->body);
        $this->validate();

        $imagePath = null;
        if ($this->image !== null) {
            $imagePath = $this->image->store('tenants/'.$this->tenant->id.'/updates', CampaignUpdate::IMAGE_DISK)
                ?: throw new RuntimeException('Could not store the update photo.');
        }

        CampaignUpdate::create([
            'campaign_id' => $this->campaignId,
            'user_id' => auth()->id(),
            'title' => array_filter($this->title),
            'body' => array_filter($this->body),
            'image_path' => $imagePath,
        ]);

        app(ActivityLog::class)->record(ActivityAction::CampaignUpdatePosted, $this->campaign, ['title' => $this->campaign->getTranslations('title')]);

        $this->resetForm();
        unset($this->updates);
        $this->status = __('Your update is on the campaign page.');
    }

    public function delete(int $updateId): void
    {
        $this->authorize('manageCampaigns', $this->tenant);
        $this->reset('status');

        $update = CampaignUpdate::query()->where('campaign_id', $this->campaignId)->findOrFail($updateId);
        if ($update->image_path !== null) {
            Storage::disk(CampaignUpdate::IMAGE_DISK)->delete($update->image_path);
        }
        $update->delete();

        app(ActivityLog::class)->record(ActivityAction::CampaignUpdateDeleted, $this->campaign, ['title' => $this->campaign->getTranslations('title')]);

        unset($this->updates);
        $this->status = __('The update was deleted.');
    }

    public function updatedImage(): void
    {
        $this->validateOnly('image');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $locales = array_keys(Locale::supported());
        $rules = ['image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120']];

        foreach ($locales as $locale) {
            $others = array_values(array_diff($locales, [$locale]));
            $otherTitles = implode(',', array_map(fn (string $other): string => "title.$other", $others));
            // At least one language; a language with a title needs its text, and the other way round.
            $rules["title.$locale"] = ['nullable', 'string', 'max:120', 'required_without:'.$otherTitles, "required_with:body.$locale"];
            $rules["body.$locale"] = ['nullable', 'string', 'max:3000', "required_with:title.$locale"];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.*.required_without' => __('Write the update in at least one language.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        $attributes = FieldNames::for(['image' => 'Photo']);
        foreach (Locale::supported() as $locale => $nativeName) {
            $attributes["title.$locale"] = mb_strtolower(__('Title'))." ($nativeName)";
            $attributes["body.$locale"] = mb_strtolower(__('Text'))." ($nativeName)";
        }

        return $attributes;
    }

    public function render(): View
    {
        return view('livewire.tenant.campaign-updates')->title(__('Campaign updates'));
    }

    private function resetForm(): void
    {
        $blank = array_fill_keys(array_keys(Locale::supported()), '');
        $this->title = $blank;
        $this->body = $blank;
        $this->image = null;
    }
}

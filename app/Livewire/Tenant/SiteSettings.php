<?php

namespace App\Livewire\Tenant;

use App\Domain\Reporting\ActivityLog;
use App\Domain\Reporting\Enums\ActivityAction;
use App\Domain\Tenancy\Attributes\AllowedWhenReadOnly;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\SiteContent;
use App\Domain\Tenancy\TenantManager;
use App\Support\FieldNames;
use App\Support\Locale;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use RuntimeException;

/**
 * The charity's public site content: hero (cover, headline, intro), about text,
 * impact numbers, contact and social links, and which sections show in what order.
 *
 * Texts are optional, but a text written in one language must be written in the other too.
 *
 * @property-read Tenant $tenant
 */
#[Layout('components.layouts.dashboard')]
class SiteSettings extends Component
{
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $cover = null;

    /** @var array<string, string> */
    public array $headline = [];

    /** @var array<string, string> */
    public array $intro = [];

    /** @var array<string, string> */
    public array $about = [];

    /** @var list<array{value: string, label: array<string, string>}> */
    public array $stats = [];

    public string $registrationNumber = '';

    /** @var list<array{question: array<string, string>, answer: array<string, string>}> */
    public array $faq = [];

    public string $phone = '';

    public string $email = '';

    public string $whatsapp = '';

    /** @var array<string, string> */
    public array $address = [];

    /** @var array<string, string> network => url */
    public array $social = [];

    /** @var list<array{key: string, visible: bool}> */
    public array $sections = [];

    public ?string $status = null;

    public function mount(): void
    {
        $this->authorize('updateSettings', $this->tenant);

        $site = $this->tenant->site();
        $this->headline = $site->translations('headline');
        $this->intro = $site->translations('intro');
        $this->about = $site->translations('about');
        $this->address = $site->translations('address');

        $blankLabel = array_fill_keys(array_keys(Locale::supported()), '');
        $this->stats = array_pad($site->rawStats(), SiteContent::MAX_STATS, ['value' => '', 'label' => $blankLabel]);

        $this->registrationNumber = $site->registrationNumber() ?? '';
        $this->faq = $site->rawFaq();
        $this->phone = $site->phone() ?? '';
        $this->email = $site->email() ?? '';
        $this->whatsapp = $site->whatsapp() !== null ? '+'.$site->whatsapp() : '';
        $this->social = array_merge(array_fill_keys(array_keys(SiteContent::SOCIAL_NETWORKS), ''), $site->social());
        $this->sections = $site->sections();
    }

    #[Computed]
    public function tenant(): Tenant
    {
        return app(TenantManager::class)->current() ?? abort(404);
    }

    /**
     * Adds an empty question row (stores nothing until Save).
     */
    #[AllowedWhenReadOnly]
    public function addQuestion(): void
    {
        if (count($this->faq) < SiteContent::MAX_FAQ) {
            $blank = array_fill_keys(array_keys(Locale::supported()), '');
            $this->faq[] = ['question' => $blank, 'answer' => $blank];
        }
    }

    #[AllowedWhenReadOnly]
    public function removeQuestion(int $index): void
    {
        unset($this->faq[$index]);
        $this->faq = array_values($this->faq);

        // Row numbers shifted, so old errors would point at the wrong rows.
        $this->resetErrorBag();
    }

    public function moveUp(int $index): void
    {
        $this->swapSections($index, $index - 1);
    }

    public function moveDown(int $index): void
    {
        $this->swapSections($index, $index + 1);
    }

    public function save(): void
    {
        $tenant = $this->tenant;
        $this->authorize('updateSettings', $tenant);
        $this->reset('status');

        $this->trimInputs();
        $this->validate();

        $site = $tenant->site();
        $coverPath = $site->coverPath();

        if ($this->cover !== null) {
            $coverPath = $this->cover->store('tenants/'.$tenant->id.'/site', SiteContent::COVER_DISK)
                ?: throw new RuntimeException('Could not store the cover photo.');
            if ($site->coverPath() !== null) {
                Storage::disk(SiteContent::COVER_DISK)->delete($site->coverPath());
            }
            $this->cover = null;
        }

        $tenant->mergeSettings(['site' => [
            'cover_path' => $coverPath,
            'headline' => $this->headline,
            'intro' => $this->intro,
            'about' => $this->about,
            'stats' => $this->stats,
            'registration_number' => $this->registrationNumber,
            // Rows left completely empty are dropped.
            'faq' => array_values(array_filter(
                $this->faq,
                fn (array $item): bool => implode('', $item['question']).implode('', $item['answer']) !== '',
            )),
            'phone' => $this->phone,
            'email' => $this->email,
            'whatsapp' => preg_replace('/\D/', '', $this->whatsapp),
            'address' => $this->address,
            'social' => array_filter($this->social),
            'sections' => array_map(
                fn (array $section): array => ['key' => $section['key'], 'visible' => (bool) $section['visible']],
                $this->sections,
            ),
        ]]);

        app(ActivityLog::class)->record(ActivityAction::SiteUpdated);

        $this->status = __('Your site was updated.');
    }

    public function removeCover(): void
    {
        $tenant = $this->tenant;
        $this->authorize('updateSettings', $tenant);

        $path = $tenant->site()->coverPath();
        if ($path === null) {
            return;
        }

        Storage::disk(SiteContent::COVER_DISK)->delete($path);
        $settings = $tenant->settings ?? [];
        $settings['site']['cover_path'] = null;
        $tenant->settings = $settings;
        $tenant->save();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'cover' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'stats' => ['array', 'max:'.SiteContent::MAX_STATS],
            'stats.*.value' => ['nullable', 'string', 'max:12'],
            'registrationNumber' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()\-]{6,30}$/'],
            'sections' => ['required', 'array', 'size:'.count(SiteContent::SECTIONS)],
            'sections.*.key' => ['required', 'distinct', Rule::in(SiteContent::SECTIONS)],
            'sections.*.visible' => ['boolean'],
        ];

        foreach (['headline' => 120, 'intro' => 300, 'about' => 3000, 'address' => 200] as $field => $max) {
            foreach ($this->pairedLocales() as $locale => $others) {
                $rules["$field.$locale"] = ['nullable', 'string', 'max:'.$max, 'required_with:'.$this->prefixed("$field.", $others)];
            }
        }

        // FAQ: a question needs its answer (and the other way round), in both languages once one is written.
        $rules['faq'] = ['array', 'max:'.SiteContent::MAX_FAQ];
        foreach ($this->pairedLocales() as $locale => $others) {
            $rules["faq.*.question.$locale"] = ['nullable', 'string', 'max:200',
                'required_with:faq.*.answer.'.$locale.','.$this->prefixed('faq.*.question.', $others)];
            $rules["faq.*.answer.$locale"] = ['nullable', 'string', 'max:1500',
                'required_with:faq.*.question.'.$locale.','.$this->prefixed('faq.*.answer.', $others)];
        }

        foreach ($this->pairedLocales() as $locale => $others) {
            $rules["stats.*.label.$locale"] = ['nullable', 'string', 'max:40', 'required_with:stats.*.value,'.$this->prefixed('stats.*.label.', $others)];
        }
        $rules['stats.*.value'][] = 'required_with:'.$this->prefixed('stats.*.label.', array_keys(Locale::supported()));

        foreach (array_keys(SiteContent::SOCIAL_NETWORKS) as $network) {
            $rules["social.$network"] = ['nullable', 'string', 'max:255', $this->socialLink($network)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => __('Use digits only, for example +966 50 123 4567.'),
            'whatsapp.regex' => __('Use digits only, for example +966 50 123 4567.'),
            // Specific keys first: Laravel uses the first message whose key matches.
            'stats.*.value.required_with' => __('Add the number for this label.'),
            'faq.*.required_with' => __('Fill in the question and the answer in both languages, or leave the row empty.'),
            '*.required_with' => __('Fill in the :attribute too, or leave both languages empty.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        $labels = ['cover' => 'Cover photo', 'registrationNumber' => 'Registration or licence number', 'phone' => 'Phone', 'email' => 'Email', 'whatsapp' => 'WhatsApp'];
        $attributes = FieldNames::for($labels);

        foreach (Locale::supported() as $locale => $nativeName) {
            foreach (['headline' => 'Headline', 'intro' => 'Introduction', 'about' => 'About text', 'address' => 'Address'] as $field => $label) {
                $attributes["$field.$locale"] = mb_strtolower(__($label))." ($nativeName)";
            }
            $attributes["stats.*.label.$locale"] = mb_strtolower(__('Label'))." ($nativeName)";
            $attributes["faq.*.question.$locale"] = mb_strtolower(__('Question'))." ($nativeName)";
            $attributes["faq.*.answer.$locale"] = mb_strtolower(__('Answer'))." ($nativeName)";
        }
        $attributes['stats.*.value'] = mb_strtolower(__('Number'));

        return $attributes;
    }

    public function updatedCover(): void
    {
        $this->validateOnly('cover');
    }

    public function sectionLabel(string $key): string
    {
        return match ($key) {
            'trust' => __('Trust & totals'),
            'faq' => __('Questions'),
            'about' => __('About'),
            'impact' => __('Impact numbers'),
            'campaigns' => __('Campaigns'),
            'contact' => __('Contact'),
            default => $key,
        };
    }

    public function render(): View
    {
        return view('livewire.tenant.site-settings', [
            'locales' => Locale::supported(),
            'networks' => [
                'facebook' => 'Facebook',
                'instagram' => 'Instagram',
                'x' => 'X',
                'youtube' => 'YouTube',
                'tiktok' => 'TikTok',
                'linkedin' => 'LinkedIn',
            ],
        ])->title(__('Site'));
    }

    private function swapSections(int $from, int $to): void
    {
        if (! isset($this->sections[$from], $this->sections[$to])) {
            return;
        }

        [$this->sections[$from], $this->sections[$to]] = [$this->sections[$to], $this->sections[$from]];
    }

    private function trimInputs(): void
    {
        foreach (['headline', 'intro', 'about', 'address', 'social'] as $field) {
            $this->{$field} = array_map(fn (mixed $value): string => trim((string) $value), $this->{$field});
        }
        foreach ($this->faq as $index => $item) {
            $this->faq[$index]['question'] = array_map(fn (mixed $value): string => trim((string) $value), $item['question']);
            $this->faq[$index]['answer'] = array_map(fn (mixed $value): string => trim((string) $value), $item['answer']);
        }
        foreach ($this->stats as $index => $stat) {
            $this->stats[$index]['value'] = trim((string) $stat['value']);
            $this->stats[$index]['label'] = array_map(fn (mixed $value): string => trim((string) $value), $stat['label']);
        }
        $this->registrationNumber = trim($this->registrationNumber);
        $this->phone = trim($this->phone);
        $this->email = trim($this->email);
        $this->whatsapp = trim($this->whatsapp);
    }

    /**
     * Each language with the list of the other languages (for "fill in both" rules).
     *
     * @return array<string, list<string>>
     */
    private function pairedLocales(): array
    {
        $locales = array_keys(Locale::supported());
        $pairs = [];
        foreach ($locales as $locale) {
            $pairs[$locale] = array_values(array_diff($locales, [$locale]));
        }

        return $pairs;
    }

    /**
     * @param  list<string>  $locales
     */
    private function prefixed(string $prefix, array $locales): string
    {
        return implode(',', array_map(fn (string $locale): string => $prefix.$locale, $locales));
    }

    private function socialLink(string $network): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($network): void {
            if (is_string($value) && $value !== '' && ! SiteContent::isAllowedSocialUrl($network, $value)) {
                $fail(__('Paste the full https:// link to your page on this network.'));
            }
        };
    }
}

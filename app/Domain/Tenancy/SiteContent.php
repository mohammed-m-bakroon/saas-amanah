<?php

namespace App\Domain\Tenancy;

use App\Support\Locale;
use Illuminate\Support\Facades\Storage;

/**
 * What a charity shows on its public site: cover photo, headline, about text,
 * impact numbers, contact details, social links and the order of sections.
 *
 * Stored in tenants.settings['site']. Like the brand colors, nothing stored is
 * trusted on the way out: unknown keys, wrong types and bad links are dropped.
 */
final class SiteContent
{
    /** Sections a charity can show, hide and reorder, in their default order. The hero is always first. */
    public const SECTIONS = ['trust', 'campaigns', 'about', 'impact', 'faq', 'contact'];

    public const MAX_STATS = 3;

    /** The charity's own questions; Amanah's standard ones about giving are always added after them. */
    public const MAX_FAQ = 8;

    public const COVER_DISK = 'public';

    /** Social networks and the hosts their links may point to. */
    public const SOCIAL_NETWORKS = [
        'facebook' => ['facebook.com', 'fb.com'],
        'instagram' => ['instagram.com'],
        'x' => ['x.com', 'twitter.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'tiktok' => ['tiktok.com'],
        'linkedin' => ['linkedin.com'],
    ];

    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(private readonly array $data) {}

    /**
     * @param  array<string, mixed>|null  $settings  the tenant's whole settings JSON
     */
    public static function fromSettings(?array $settings): self
    {
        $site = $settings['site'] ?? [];

        return new self(is_array($site) ? $site : []);
    }

    public function coverPath(): ?string
    {
        $path = $this->data['cover_path'] ?? null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function coverUrl(): ?string
    {
        $path = $this->coverPath();

        return $path === null ? null : Storage::disk(self::COVER_DISK)->url($path);
    }

    /**
     * A translated text (headline, intro, about, address) in the current language,
     * falling back to the other language when this one is empty.
     */
    public function text(string $key, ?string $locale = null): string
    {
        $translations = $this->translations($key);
        $locale ??= app()->getLocale();

        if (($translations[$locale] ?? '') !== '') {
            return $translations[$locale];
        }

        return (string) collect($translations)->first(fn (string $value): bool => $value !== '', '');
    }

    /**
     * Every supported language, empty string when missing (for the settings form).
     *
     * @return array<string, string>
     */
    public function translations(string $key): array
    {
        $stored = $this->data[$key] ?? [];

        return self::cleanTranslations(is_array($stored) ? $stored : []);
    }

    /**
     * Impact numbers as stored, cleaned (for the settings form).
     *
     * @return list<array{value: string, label: array<string, string>}>
     */
    public function rawStats(): array
    {
        $stats = [];
        foreach (array_slice((array) ($this->data['stats'] ?? []), 0, self::MAX_STATS) as $stat) {
            if (! is_array($stat)) {
                continue;
            }
            $stats[] = [
                'value' => self::cleanString($stat['value'] ?? ''),
                'label' => self::cleanTranslations(is_array($stat['label'] ?? null) ? $stat['label'] : []),
            ];
        }

        return $stats;
    }

    /**
     * Impact numbers that have a value, with the label in the current language.
     *
     * @return list<array{value: string, label: string}>
     */
    public function stats(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $stats = [];
        foreach ($this->rawStats() as $stat) {
            if ($stat['value'] === '') {
                continue;
            }
            $label = $stat['label'][$locale] !== '' ? $stat['label'][$locale] : (string) collect($stat['label'])->first(fn (string $v): bool => $v !== '', '');
            $stats[] = ['value' => $stat['value'], 'label' => $label];
        }

        return $stats;
    }

    /**
     * The charity's questions as stored, cleaned (for the settings form).
     *
     * @return list<array{question: array<string, string>, answer: array<string, string>}>
     */
    public function rawFaq(): array
    {
        $items = [];
        foreach (array_slice((array) ($this->data['faq'] ?? []), 0, self::MAX_FAQ) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $items[] = [
                'question' => self::cleanTranslations(is_array($item['question'] ?? null) ? $item['question'] : []),
                'answer' => self::cleanTranslations(is_array($item['answer'] ?? null) ? $item['answer'] : []),
            ];
        }

        return $items;
    }

    /**
     * The charity's questions that have a question and an answer, in the current language (or the other
     * one when this one is empty).
     *
     * @return list<array{question: string, answer: string}>
     */
    public function faq(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $pick = fn (array $values): string => $values[$locale] !== '' ? $values[$locale] : (string) collect($values)->first(fn (string $v): bool => $v !== '', '');

        $items = [];
        foreach ($this->rawFaq() as $item) {
            $question = $pick($item['question']);
            $answer = $pick($item['answer']);
            if ($question !== '' && $answer !== '') {
                $items[] = ['question' => $question, 'answer' => $answer];
            }
        }

        return $items;
    }

    public function phone(): ?string
    {
        return self::cleanString($this->data['phone'] ?? '') ?: null;
    }

    public function email(): ?string
    {
        $email = self::cleanString($this->data['email'] ?? '');

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    /**
     * WhatsApp number as digits only (international format, no +).
     */
    public function whatsapp(): ?string
    {
        $digits = preg_replace('/\D/', '', self::cleanString($this->data['whatsapp'] ?? '')) ?? '';

        return strlen($digits) >= 6 ? $digits : null;
    }

    public function whatsappUrl(): ?string
    {
        $number = $this->whatsapp();

        return $number === null ? null : 'https://wa.me/'.$number;
    }

    /**
     * Social links that are https and point to the network's own site.
     *
     * @return array<string, string> network => url
     */
    public function social(): array
    {
        $stored = (array) ($this->data['social'] ?? []);
        $links = [];
        foreach (array_keys(self::SOCIAL_NETWORKS) as $network) {
            $url = self::cleanString($stored[$network] ?? '');
            if ($url !== '' && self::isAllowedSocialUrl($network, $url)) {
                $links[$network] = $url;
            }
        }

        return $links;
    }

    public function hasContact(): bool
    {
        return $this->phone() !== null || $this->email() !== null || $this->whatsapp() !== null
            || $this->text('address') !== '' || $this->social() !== [];
    }

    /**
     * The charity's registration / licence number, shown as a trust sign (optional).
     */
    public function registrationNumber(): ?string
    {
        return self::cleanString($this->data['registration_number'] ?? '') ?: null;
    }

    /**
     * Every section exactly once, in the charity's order. A section it never placed (e.g. one added
     * to Amanah later) goes where it sits in the default order — right after the section that
     * precedes it there — and is visible.
     *
     * @return list<array{key: string, visible: bool}>
     */
    public function sections(): array
    {
        $sections = [];
        foreach ((array) ($this->data['sections'] ?? []) as $section) {
            $key = is_array($section) ? ($section['key'] ?? null) : null;
            if (in_array($key, self::SECTIONS, true) && ! isset($sections[$key])) {
                $sections[$key] = ['key' => $key, 'visible' => (bool) ($section['visible'] ?? true)];
            }
        }

        $ordered = array_values($sections);
        foreach (self::SECTIONS as $index => $key) {
            if (isset($sections[$key])) {
                continue;
            }
            $found = $index > 0 ? array_search(self::SECTIONS[$index - 1], array_column($ordered, 'key'), true) : false;
            $position = $index === 0 ? 0 : ($found === false ? count($ordered) : $found + 1);
            array_splice($ordered, $position, 0, [['key' => $key, 'visible' => true]]);
            $sections[$key] = true;
        }

        return $ordered;
    }

    /**
     * Keys of the sections to render, in order.
     *
     * @return list<string>
     */
    public function visibleSections(): array
    {
        return array_values(array_map(
            fn (array $section): string => $section['key'],
            array_filter($this->sections(), fn (array $section): bool => $section['visible']),
        ));
    }

    public static function isAllowedSocialUrl(string $network, string $url): bool
    {
        if (! isset(self::SOCIAL_NETWORKS[$network]) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! isset($parts['host'])) {
            return false;
        }

        $host = strtolower($parts['host']);
        foreach (self::SOCIAL_NETWORKS[$network] as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, string>
     */
    private static function cleanTranslations(array $values): array
    {
        $clean = [];
        foreach (array_keys(Locale::supported()) as $locale) {
            $clean[$locale] = self::cleanString($values[$locale] ?? '');
        }

        return $clean;
    }

    private static function cleanString(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}

{{--
    Shared <head> for the dashboard and public layouts. Expects $pageTitle, $currentTenant, optional
    $metaDescription. The public layout also passes $share = [url, image, type, schema]: the canonical link,
    the preview shown when a page is shared (Open Graph / X cards) and Google's structured data (JSON-LD,
    printed with < and > escaped so stored text can never close the script).
--}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $pageTitle }}</title>
@isset($metaDescription)
    <meta name="description" content="{{ $metaDescription }}">
@endisset
@isset($share)
    <link rel="canonical" href="{{ $share['url'] }}">
    <meta property="og:site_name" content="{{ $currentTenant?->name ?? config('app.name') }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    @isset($metaDescription)
        <meta property="og:description" content="{{ $metaDescription }}">
    @endisset
    <meta property="og:url" content="{{ $share['url'] }}">
    <meta property="og:type" content="{{ $share['type'] ?? 'website' }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'ar' ? 'ar_AR' : 'en_US' }}">
    @if (! empty($share['image']))
        <meta property="og:image" content="{{ $share['image'] }}">
        <meta name="twitter:card" content="summary_large_image">
    @else
        <meta name="twitter:card" content="summary">
    @endif
    @if (! empty($share['schema']))
        <script type="application/ld+json">{!! json_encode($share['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endif
@endisset
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=cairo:400,500,600,700&display=swap" rel="stylesheet">
@vite(['resources/css/app.css', 'resources/js/app.js'])
{{-- Charity branding (FR-03) on a charity's subdomain; Amanah's own colors on the platform domain.
     Tenant color accessors only ever return #rrggbb. --}}
<style>
    :root {
        --brand-primary: {{ $currentTenant?->primaryColor() ?? 'var(--color-primary)' }};
        --brand-secondary: {{ $currentTenant?->secondaryColor() ?? 'var(--color-primary)' }};
        --brand-on-primary: {{ $currentTenant?->brandTextColor() ?? 'var(--color-on-primary)' }};
    }
</style>

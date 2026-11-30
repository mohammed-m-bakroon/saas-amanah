{{-- Shared <head> for the dashboard and public layouts. Expects $pageTitle, $currentTenant, optional $metaDescription. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $pageTitle }}</title>
@isset($metaDescription)
    <meta name="description" content="{{ $metaDescription }}">
@endisset
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=ibm-plex-sans-arabic:400,500,600,700&display=swap" rel="stylesheet">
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

@php
    use App\Domain\Accounts\Enums\TenantRole;

    $role = TenantRole::tryFrom((string) auth()->user()->getRoleNames()->first());
    $link = 'inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2 hover:text-primary-hover';
@endphp
<x-layouts.app :title="__('Dashboard')">
    @if (session('status'))
        <p class="mb-6 rounded-md border border-success/20 bg-success-bg p-3 text-sm text-success" role="status">{{ session('status') }}</p>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Welcome to your dashboard') }}</h1>
        <nav class="flex gap-4" aria-label="{{ __('Dashboard') }}">
            @can('viewCampaigns', $tenant)
                <a href="{{ route('tenant.campaigns') }}" class="{{ $link }}">{{ __('Campaigns') }}</a>
            @endcan
            @can('manageTeam', $tenant)
                <a href="{{ route('tenant.team') }}" class="{{ $link }}">{{ __('Team') }}</a>
            @endcan
            @can('updateSettings', $tenant)
                <a href="{{ route('tenant.onboarding') }}" class="{{ $link }}">{{ __('Branding & settings') }}</a>
            @endcan
        </nav>
    </div>

    <dl class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <dt class="text-sm text-muted-foreground">{{ __('Charity') }}</dt>
            <dd class="mt-1 font-semibold text-foreground">{{ $tenant->name }}</dd>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <dt class="text-sm text-muted-foreground">{{ __('Your role') }}</dt>
            <dd class="mt-1 font-semibold text-foreground">{{ $role?->label() ?? '—' }}</dd>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <dt class="text-sm text-muted-foreground">{{ __('Currency') }}</dt>
            <dd class="mt-1 font-semibold text-foreground" dir="ltr">{{ $tenant->currency() }}</dd>
        </div>
        <div class="rounded-lg border border-border bg-card p-4 shadow-sm">
            <dt class="text-sm text-muted-foreground">{{ __('Public site') }}</dt>
            <dd class="mt-1 truncate font-semibold" dir="ltr">
                <a href="{{ $tenant->url() }}" class="text-primary underline underline-offset-2 hover:text-primary-hover">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>
            </dd>
        </div>
    </dl>
</x-layouts.app>

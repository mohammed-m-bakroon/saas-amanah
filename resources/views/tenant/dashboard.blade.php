@php
    use App\Domain\Accounts\Enums\TenantRole;

    $role = TenantRole::tryFrom((string) auth()->user()->getRoleNames()->first());
@endphp
<x-layouts.app :title="__('Dashboard')">
    @if (session('status'))
        <p class="mb-6 rounded-md bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-bold">{{ __('Welcome to your dashboard') }}</h1>
        <div class="flex gap-4">
            @can('manageTeam', $tenant)
                <a href="{{ route('tenant.team') }}" class="text-sm font-medium text-[var(--brand-primary)] underline">{{ __('Team') }}</a>
            @endcan
            @can('updateSettings', $tenant)
                <a href="{{ route('tenant.onboarding') }}" class="text-sm font-medium text-[var(--brand-primary)] underline">{{ __('Branding & settings') }}</a>
            @endcan
        </div>
    </div>

    <dl class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Charity') }}</dt>
            <dd class="mt-1 font-semibold">{{ $tenant->name }}</dd>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Your role') }}</dt>
            <dd class="mt-1 font-semibold">{{ $role?->label() ?? '—' }}</dd>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Currency') }}</dt>
            <dd class="mt-1 font-semibold" dir="ltr">{{ $tenant->currency() }}</dd>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Public site') }}</dt>
            <dd class="mt-1 font-semibold" dir="ltr">
                <a href="{{ $tenant->url() }}" class="text-[var(--brand-primary)] underline">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>
            </dd>
        </div>
    </dl>
</x-layouts.app>

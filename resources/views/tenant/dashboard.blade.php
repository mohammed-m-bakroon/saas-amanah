@php
    use App\Domain\Accounts\Enums\TenantRole;

    $role = TenantRole::tryFrom((string) auth()->user()->getRoleNames()->first());
@endphp
<x-layouts.app :title="__('Dashboard')">
    <h1 class="text-2xl font-bold">{{ __('Welcome to your dashboard') }}</h1>

    <dl class="mt-6 grid gap-4 sm:grid-cols-3">
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Charity') }}</dt>
            <dd class="mt-1 font-semibold">{{ $tenant->name }}</dd>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Your role') }}</dt>
            <dd class="mt-1 font-semibold">{{ $role?->label() ?? '—' }}</dd>
        </div>
        <div class="rounded-lg bg-white p-4 shadow-sm">
            <dt class="text-sm text-gray-500">{{ __('Public site') }}</dt>
            <dd class="mt-1 font-semibold" dir="ltr">
                <a href="{{ $tenant->url() }}" class="text-emerald-700 underline">{{ $tenant->subdomain }}.{{ config('tenancy.central_domain') }}</a>
            </dd>
        </div>
    </dl>
</x-layouts.app>

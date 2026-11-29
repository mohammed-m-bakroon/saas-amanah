<x-layouts.app :title="__('Your charities')">
    <div class="mx-auto max-w-md">
        <h1 class="text-2xl font-bold">{{ __('Your charities') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ __('Choose the charity you want to work on.') }}</p>

        <ul class="mt-6 space-y-3">
            @foreach (auth()->user()->tenants()->orderBy('name')->get() as $charity)
                <li>
                    <a href="{{ $charity->url('dashboard') }}" class="flex items-center justify-between rounded-lg bg-white p-4 shadow-sm hover:bg-gray-50">
                        <span class="font-semibold">{{ $charity->name }}</span>
                        <span class="text-sm text-gray-500" dir="ltr">{{ $charity->subdomain }}.{{ config('tenancy.central_domain') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</x-layouts.app>

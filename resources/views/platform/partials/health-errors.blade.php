{{-- Week 8: latest unresolved Sentry errors (App\Domain\Platform\SentryIssues), on /admin/health. --}}
@php
    use App\Domain\Platform\SentryIssues;
@endphp
<x-card class="mt-6" :heading="__('Latest errors')" :description="__('Unresolved errors reported to Sentry in the last 14 days.')" :padded="false">
    @if ($sentry['link'])
        <x-slot:actions>
            <a href="{{ $sentry['link'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-semibold text-primary-ink hover:bg-muted">
                <x-icon name="external" class="size-4" />{{ __('Open Sentry') }}
            </a>
        </x-slot:actions>
    @endif

    @if ($sentry['status'] === SentryIssues::OFF)
        <p class="p-5 text-sm text-muted-foreground">
            {{ __('Not connected. Add SENTRY_API_TOKEN, SENTRY_ORG and SENTRY_PROJECT to .env to list errors here.') }}
        </p>
    @elseif ($sentry['status'] === SentryIssues::ERROR)
        <p class="p-5 text-sm text-destructive">{{ __('Sentry could not be reached. Check the token, the organization and the project.') }}</p>
    @else
        <ul class="divide-y divide-border">
            @forelse ($sentry['issues'] as $issue)
                <li class="flex items-start gap-3 px-5 py-3">
                    <div class="min-w-0 flex-1">
                        <a href="{{ $issue['url'] }}" target="_blank" rel="noopener noreferrer" class="block truncate font-medium text-foreground hover:text-primary-ink hover:underline" dir="ltr" title="{{ $issue['title'] }}">{{ $issue['title'] }}</a>
                        @if ($issue['culprit'] !== '')
                            <p class="truncate text-sm text-muted-foreground" dir="ltr">{{ $issue['culprit'] }}</p>
                        @endif
                        <p class="text-xs text-muted-foreground">
                            {{ trans_choice('{1} :count time|[2,*] :count times', $issue['count'], ['count' => number_format($issue['count'])]) }}
                            @if ($issue['last_seen'])
                                · {{ __('last :when', ['when' => $issue['last_seen']->diffForHumans()]) }}
                            @endif
                        </p>
                    </div>
                    <x-badge :color="in_array($issue['level'], ['fatal', 'error'], true) ? 'danger' : 'warning'" dir="ltr">{{ $issue['id'] }}</x-badge>
                </li>
            @empty
                <li class="px-5 py-4 text-sm text-success">{{ __('No unresolved errors in the last 14 days.') }}</li>
            @endforelse
        </ul>
    @endif
</x-card>

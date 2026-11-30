@php
    $control = 'mt-1 block min-h-11 w-full rounded-md border bg-card px-3 py-2 text-base text-foreground';
    $card = 'rounded-lg border border-border bg-card p-6 shadow-sm';
    $link = 'inline-flex min-h-11 items-center font-medium underline underline-offset-2';
@endphp

<div class="mx-auto max-w-3xl space-y-8">
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-bold text-foreground">{{ __('Team') }}</h1>
        <a href="{{ route('tenant.dashboard') }}" class="{{ $link }} text-sm text-primary hover:text-primary-hover">{{ __('Dashboard') }}</a>
    </div>

    @if ($status)
        <p class="rounded-md border border-success/20 bg-success-bg p-3 text-sm text-success" role="status">{{ $status }}</p>
    @endif

    {{-- Invite --}}
    <section class="{{ $card }}" aria-labelledby="invite-heading">
        <h2 id="invite-heading" class="text-lg font-semibold text-foreground">{{ __('Invite team members') }}</h2>

        <form wire:submit="invite" class="mt-4 space-y-3">
            @error('invites') <p class="text-sm text-destructive" role="alert">{{ $message }}</p> @enderror

            @foreach ($invites as $i => $row)
                @php
                    $emailError = $errors->first("invites.$i.email");
                    $roleError = $errors->first("invites.$i.role");
                @endphp
                <div class="grid gap-3 sm:grid-cols-[1fr_12rem_2.75rem] sm:items-start" wire:key="invite-row-{{ $i }}">
                    <div>
                        <label for="invite-{{ $i }}-email" @class(['block text-sm font-medium text-foreground', 'sm:sr-only' => $i > 0])>
                            {{ __('Email') }} <span class="text-destructive" aria-hidden="true">*</span>
                        </label>
                        <input id="invite-{{ $i }}-email" type="email" wire:model="invites.{{ $i }}.email"
                            dir="ltr" autocomplete="off" placeholder="name@example.com"
                            @if ($emailError) aria-invalid="true" aria-describedby="invite-{{ $i }}-email-error" @endif
                            @class([$control, 'border-destructive' => $emailError, 'border-input' => ! $emailError])>
                        @if ($emailError)
                            <p id="invite-{{ $i }}-email-error" class="mt-1 text-sm text-destructive">{{ $emailError }}</p>
                        @endif
                    </div>

                    <div>
                        <label for="invite-{{ $i }}-role" @class(['block text-sm font-medium text-foreground', 'sm:sr-only' => $i > 0])>
                            {{ __('Role') }}
                        </label>
                        <select id="invite-{{ $i }}-role" wire:model="invites.{{ $i }}.role"
                            @if ($roleError) aria-invalid="true" aria-describedby="invite-{{ $i }}-role-error" @endif
                            @class([$control, 'border-destructive' => $roleError, 'border-input' => ! $roleError])>
                            @foreach ($assignableRoles as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        @if ($roleError) <p id="invite-{{ $i }}-role-error" class="mt-1 text-sm text-destructive">{{ $roleError }}</p> @endif
                    </div>

                    <div @class(['sm:pt-7' => $i === 0, 'sm:pt-1' => $i > 0])>
                        @if (count($invites) > 1)
                            <button type="button" wire:click="removeRow({{ $i }})"
                                aria-label="{{ __('Remove row :number', ['number' => $i + 1]) }}"
                                class="inline-flex size-11 items-center justify-center rounded-md border border-input bg-card text-muted-foreground transition-colors duration-150 hover:bg-muted hover:text-destructive">
                                <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                                </svg>
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                @if (count($invites) < $this->rowLimit())
                    <button type="button" wire:click="addRow" class="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-primary hover:text-primary-hover hover:underline">
                        <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" />
                        </svg>
                        {{ __('Add another member') }}
                    </button>
                @else
                    <p class="text-sm text-muted-foreground">{{ __('You can invite up to :max people at a time.', ['max' => $this->rowLimit()]) }}</p>
                @endif

                <x-button wire:loading.attr="disabled" wire:target="invite">
                    {{ count($invites) > 1 ? __('Send invitations') : __('Send invitation') }}
                </x-button>
            </div>
        </form>
    </section>

    {{-- Members --}}
    <section class="{{ $card }}" aria-labelledby="members-heading">
        <h2 id="members-heading" class="text-lg font-semibold text-foreground">{{ __('Members') }}</h2>

        <ul class="mt-4 divide-y divide-border">
            @foreach ($this->members as $member)
                <li class="flex flex-wrap items-center justify-between gap-4 py-3" wire:key="member-{{ $member->id }}">
                    <div class="min-w-0">
                        <p class="font-medium text-foreground">
                            {{ $member->name }}
                            @if ($member->is(auth()->user()))<span class="text-sm text-muted-foreground">({{ __('you') }})</span>@endif
                        </p>
                        <p class="truncate text-sm text-muted-foreground" dir="ltr">{{ $member->email }}</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="rounded-full bg-muted px-3 py-1 text-xs font-medium text-foreground">{{ $this->roleOf($member)?->label() ?? '—' }}</span>
                        @can('removeMember', [$this->tenant, $member])
                            <button type="button" wire:click="remove({{ $member->id }})"
                                wire:confirm="{{ __('Remove :name from the team?', ['name' => $member->name]) }}"
                                class="{{ $link }} text-sm text-destructive">{{ __('Remove') }}</button>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Pending invitations --}}
    <section class="{{ $card }}" aria-labelledby="invitations-heading">
        <h2 id="invitations-heading" class="text-lg font-semibold text-foreground">{{ __('Pending invitations') }}</h2>

        @if ($this->invitations->isEmpty())
            <p class="mt-4 text-sm text-muted-foreground">{{ __('No pending invitations.') }}</p>
        @else
            <ul class="mt-4 divide-y divide-border">
                @foreach ($this->invitations as $invitation)
                    <li class="flex flex-wrap items-center justify-between gap-4 py-3" wire:key="invitation-{{ $invitation->id }}">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-foreground" dir="ltr">{{ $invitation->email }}</p>
                            <p class="text-sm text-muted-foreground">
                                {{ $invitation->role->label() }} ·
                                @if ($invitation->isExpired())
                                    <span class="font-medium text-destructive">{{ __('Expired') }}</span>
                                @else
                                    {{ __('Expires :date', ['date' => $invitation->expires_at->translatedFormat('j F Y')]) }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-4 text-sm">
                            @can('inviteAs', [$this->tenant, $invitation->role])
                                <button type="button" wire:click="resend({{ $invitation->id }})" class="{{ $link }} text-primary hover:text-primary-hover">{{ __('Resend') }}</button>
                            @endcan
                            <button type="button" wire:click="revoke({{ $invitation->id }})" class="{{ $link }} text-destructive">{{ __('Cancel') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

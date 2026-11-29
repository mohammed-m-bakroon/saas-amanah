<div class="mx-auto max-w-3xl space-y-8">
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-bold">{{ __('Team') }}</h1>
        <a href="{{ route('tenant.dashboard') }}" class="text-sm font-medium text-[var(--brand-primary)] underline">{{ __('Dashboard') }}</a>
    </div>

    @if ($status)
        <p class="rounded-md bg-emerald-50 p-3 text-sm text-emerald-800" role="status">{{ $status }}</p>
    @endif

    {{-- Invite --}}
    <section class="rounded-lg bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold">{{ __('Invite team members') }}</h2>

        <form wire:submit="invite" class="mt-4 space-y-3">
            @error('invites') <p class="text-sm text-red-600" role="alert">{{ $message }}</p> @enderror

            @foreach ($invites as $i => $row)
                @php
                    $emailError = $errors->first("invites.$i.email");
                    $roleError = $errors->first("invites.$i.role");
                @endphp
                <div class="grid gap-3 sm:grid-cols-[1fr_12rem_2.5rem] sm:items-start" wire:key="invite-row-{{ $i }}">
                    <div>
                        <label for="invite-{{ $i }}-email" @class(['block text-sm font-medium text-gray-700', 'sm:sr-only' => $i > 0])>
                            {{ __('Email') }} <span class="text-red-600" aria-hidden="true">*</span>
                        </label>
                        <input id="invite-{{ $i }}-email" type="email" wire:model="invites.{{ $i }}.email"
                            dir="ltr" autocomplete="off" placeholder="name@example.com"
                            @if ($emailError) aria-invalid="true" aria-describedby="invite-{{ $i }}-email-error" @endif
                            @class([
                                'mt-1 block w-full rounded-md border px-3 py-2 shadow-sm',
                                'border-red-500 bg-red-50' => $emailError,
                                'border-gray-300' => ! $emailError,
                            ])>
                        @if ($emailError)
                            <p id="invite-{{ $i }}-email-error" class="mt-1 text-sm text-red-600">{{ $emailError }}</p>
                        @endif
                    </div>

                    <div>
                        <label for="invite-{{ $i }}-role" @class(['block text-sm font-medium text-gray-700', 'sm:sr-only' => $i > 0])>
                            {{ __('Role') }}
                        </label>
                        <select id="invite-{{ $i }}-role" wire:model="invites.{{ $i }}.role"
                            @class([
                                'mt-1 block w-full rounded-md border px-3 py-2 shadow-sm',
                                'border-red-500' => $roleError,
                                'border-gray-300' => ! $roleError,
                            ])>
                            @foreach ($assignableRoles as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </select>
                        @if ($roleError) <p class="mt-1 text-sm text-red-600">{{ $roleError }}</p> @endif
                    </div>

                    <div @class(['sm:pt-7' => $i === 0, 'sm:pt-1' => $i > 0])>
                        @if (count($invites) > 1)
                            <button type="button" wire:click="removeRow({{ $i }})"
                                aria-label="{{ __('Remove row :number', ['number' => $i + 1]) }}"
                                class="h-10 w-10 rounded-md border border-gray-300 text-gray-500 hover:bg-gray-50 hover:text-red-700">✕</button>
                        @endif
                    </div>
                </div>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4">
                @if (count($invites) < $this->rowLimit())
                    <button type="button" wire:click="addRow" class="text-sm font-medium text-[var(--brand-primary)] hover:underline">
                        + {{ __('Add another member') }}
                    </button>
                @else
                    <p class="text-sm text-gray-500">{{ __('You can invite up to :max people at a time.', ['max' => $this->rowLimit()]) }}</p>
                @endif

                <button type="submit" wire:loading.attr="disabled" wire:target="invite"
                    class="rounded-md bg-[var(--brand-primary)] px-4 py-2 font-semibold text-white hover:opacity-90 disabled:opacity-60">
                    {{ count($invites) > 1 ? __('Send invitations') : __('Send invitation') }}
                </button>
            </div>
        </form>
    </section>

    {{-- Members --}}
    <section class="rounded-lg bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold">{{ __('Members') }}</h2>

        <ul class="mt-4 divide-y divide-gray-100">
            @foreach ($this->members as $member)
                <li class="flex items-center justify-between gap-4 py-3" wire:key="member-{{ $member->id }}">
                    <div>
                        <p class="font-medium">
                            {{ $member->name }}
                            @if ($member->is(auth()->user()))<span class="text-xs text-gray-500">({{ __('you') }})</span>@endif
                        </p>
                        <p class="text-sm text-gray-500" dir="ltr">{{ $member->email }}</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700">{{ $this->roleOf($member)?->label() ?? '—' }}</span>
                        @can('removeMember', [$this->tenant, $member])
                            <button type="button" wire:click="remove({{ $member->id }})"
                                wire:confirm="{{ __('Remove :name from the team?', ['name' => $member->name]) }}"
                                class="text-sm text-red-700 underline">{{ __('Remove') }}</button>
                        @endcan
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Pending invitations --}}
    <section class="rounded-lg bg-white p-6 shadow-sm">
        <h2 class="text-lg font-semibold">{{ __('Pending invitations') }}</h2>

        @if ($this->invitations->isEmpty())
            <p class="mt-4 text-sm text-gray-500">{{ __('No pending invitations.') }}</p>
        @else
            <ul class="mt-4 divide-y divide-gray-100">
                @foreach ($this->invitations as $invitation)
                    <li class="flex flex-wrap items-center justify-between gap-4 py-3" wire:key="invitation-{{ $invitation->id }}">
                        <div>
                            <p class="font-medium" dir="ltr">{{ $invitation->email }}</p>
                            <p class="text-sm text-gray-500">
                                {{ $invitation->role->label() }} ·
                                @if ($invitation->isExpired())
                                    <span class="text-red-700">{{ __('Expired') }}</span>
                                @else
                                    {{ __('Expires :date', ['date' => $invitation->expires_at->translatedFormat('j F Y')]) }}
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-4 text-sm">
                            @can('inviteAs', [$this->tenant, $invitation->role])
                                <button type="button" wire:click="resend({{ $invitation->id }})" class="text-[var(--brand-primary)] underline">{{ __('Resend') }}</button>
                            @endcan
                            <button type="button" wire:click="revoke({{ $invitation->id }})" class="text-red-700 underline">{{ __('Cancel') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

@php
    use App\Domain\Accounts\Enums\TenantRole;

    $roleColor = fn (?TenantRole $role): string => match ($role) {
        TenantRole::Owner => 'primary',
        TenantRole::Admin => 'success',
        default => 'gray',
    };
    $initials = fn (string $name): string => collect(preg_split('/\s+/u', trim($name)) ?: [])->filter()->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');

    $tableCard = 'overflow-hidden rounded-3xl border border-border/60 bg-card shadow-soft';
    $th = 'px-4 py-3 text-start text-xs font-semibold text-muted-foreground';
    $td = 'px-4 py-3 text-sm';
    $rowAction = 'inline-flex min-h-11 items-center gap-1 rounded-xl px-2.5 text-sm font-medium transition-colors duration-150';
    $seatsLeft = $this->seatsLeft();
    $maxRows = $this->maxRows();
    $plan = $this->tenant->currentPlan();
@endphp

<div class="max-w-5xl space-y-8">
    <x-page-header :title="__('Team')" :description="__('Invite the people who run your charity and choose what each one can do.')" />

    @if ($status)
        <p class="flex items-center gap-2 rounded-2xl bg-success-bg p-3 text-sm font-medium text-success ring-1 ring-success/20" role="status">
            <x-icon name="check-circle" class="size-5" />{{ $status }}
        </p>
    @endif

    @if ($error)
        <p class="flex items-center gap-2 rounded-2xl bg-destructive/10 p-3 text-sm font-medium text-destructive ring-1 ring-destructive/20" role="alert">
            <x-icon name="warning" class="size-5" />{{ $error }}
        </p>
    @endif

    {{-- Invite --}}
    <x-form.section :heading="__('Invite team members')" :description="__('Owners and Admins manage campaigns and settings. Accountants can only view.')">
        <form wire:submit="invite" class="space-y-4">
            {{-- FR-09: how many people the plan still allows; a full team cannot send. --}}
            @if ($seatsLeft === 0)
                <div class="flex items-start gap-3 rounded-2xl bg-warning-bg p-4 text-sm text-warning ring-1 ring-warning/25" role="status">
                    <x-icon name="warning" class="mt-0.5 size-5" />
                    <div>
                        <p class="font-medium">
                            {{ $plan === null
                                ? __('Choose a plan to invite team members.')
                                : __('Your team is full.').' '.__('Your :plan plan allows :count team members, including pending invitations.', ['plan' => $plan->name(), 'count' => $plan->limit(\App\Domain\Billing\PlanLimits::TEAM_MEMBERS)]) }}
                        </p>
                        <p class="mt-1 text-foreground">{{ __('Remove a member or cancel an invitation, or upgrade your plan.') }}</p>
                        @can('manageBilling', $this->tenant)
                            <a href="{{ route('tenant.billing') }}" class="mt-1 inline-flex min-h-11 items-center font-semibold text-primary-ink underline underline-offset-2 hover:text-primary-ink-hover">{{ __('See plans') }}</a>
                        @endcan
                    </div>
                </div>
            @elseif ($seatsLeft !== null)
                <p class="flex items-start gap-2 rounded-xl bg-canvas p-3 text-sm text-muted-foreground">
                    <x-icon name="info" class="mt-0.5 size-5 shrink-0 text-primary-ink" />
                    <span>
                        {{ __('Your :plan plan allows :count team members, including pending invitations.', ['plan' => $plan->name(), 'count' => $plan->limit(\App\Domain\Billing\PlanLimits::TEAM_MEMBERS)]) }}
                        <span class="font-semibold text-foreground">{{ trans_choice('You can invite :count more person.|You can invite :count more people.', $seatsLeft) }}</span>
                    </span>
                </p>
            @endif

            @error('invites') <p class="text-sm text-destructive" role="alert">{{ $message }}</p> @enderror

            <fieldset @disabled($seatsLeft === 0) class="space-y-4 disabled:opacity-60">
            <legend class="sr-only">{{ __('Invite team members') }}</legend>
            <div class="space-y-3">
                @foreach ($invites as $i => $row)
                    <div class="grid gap-3 sm:grid-cols-[1fr_11rem_2.75rem] sm:items-start" wire:key="invite-row-{{ $i }}">
                        <x-form.input :id="'invite-'.$i.'-email'" type="email" :label="__('Email')" required :sr-label="$i > 0"
                            wire:model="invites.{{ $i }}.email" prefix-icon="mail" dir="ltr" autocomplete="off" placeholder="name@example.com" />

                        <x-form.select :id="'invite-'.$i.'-role'" :label="__('Role')" :sr-label="$i > 0" wire:model="invites.{{ $i }}.role">
                            @foreach ($assignableRoles as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-form.select>

                        <div @class(['sm:pt-8' => $i === 0])>
                            @if (count($invites) > 1)
                                <button type="button" wire:click="removeRow({{ $i }})"
                                    aria-label="{{ __('Remove row :number', ['number' => $i + 1]) }}"
                                    class="inline-flex size-11 items-center justify-center rounded-xl text-muted-foreground transition-colors duration-150 hover:bg-destructive/10 hover:text-destructive">
                                    <x-icon name="trash" />
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($seatsLeft === 0)
                {{-- Nothing to add: the notice above explains why. --}}
            @elseif (count($invites) < $maxRows)
                <button type="button" wire:click="addRow" class="inline-flex min-h-11 w-full items-center justify-center gap-1 rounded-xl border-2 border-dashed border-foreground/15 text-sm font-medium text-primary-ink transition-colors duration-150 hover:border-primary-ink hover:bg-primary/5">
                    <x-icon name="plus" class="size-4" />
                    {{ __('Add another member') }}
                </button>
            @elseif ($maxRows < $this->rowLimit())
                <p class="text-sm text-muted-foreground">{{ __('That is everyone your plan has room for right now.') }}</p>
            @else
                <p class="text-sm text-muted-foreground">{{ __('You can invite up to :max people at a time.', ['max' => $this->rowLimit()]) }}</p>
            @endif

            <div class="border-t border-border pt-4">
                <x-button loading wire:target="invite">
                    <x-icon name="user-plus" class="size-5" />
                    {{ count($invites) > 1 ? __('Send invitations') : __('Send invitation') }}
                </x-button>
            </div>
            </fieldset>
        </form>
    </x-form.section>

    {{-- Members table --}}
    <section class="{{ $tableCard }}" aria-labelledby="members-heading">
        <div class="flex items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <div>
                <h2 id="members-heading" class="text-base font-semibold leading-6 text-foreground">{{ __('Members') }}</h2>
                <p class="text-sm text-muted-foreground">{{ trans_choice(':count person has access to this dashboard.|:count people have access to this dashboard.', $this->members->count()) }}</p>
            </div>
        </div>

        <div class="overflow-x-auto border-t border-border">
            <table class="w-full min-w-[40rem]">
                <thead class="border-b border-border bg-muted/60">
                    <tr>
                        <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Name') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Role') }}</th>
                        <th scope="col" class="{{ $th }}">{{ __('Joined') }}</th>
                        <th scope="col" class="{{ $th }} sm:pe-6"><span class="sr-only">{{ __('Actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($this->members as $member)
                        @php($role = $this->roleOf($member))
                        <tr class="transition-colors duration-75 hover:bg-canvas/50" wire:key="member-{{ $member->id }}">
                            <td class="{{ $td }} sm:ps-6">
                                <div class="flex items-center gap-3">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary-ink" aria-hidden="true">{{ $initials($member->name) }}</span>
                                    <div class="min-w-0">
                                        <p class="font-medium text-foreground">
                                            {{ $member->name }}
                                            @if ($member->is(auth()->user()))<span class="font-normal text-muted-foreground">({{ __('you') }})</span>@endif
                                        </p>
                                        <p class="truncate text-muted-foreground" dir="ltr">{{ $member->email }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="{{ $td }}"><x-badge :color="$roleColor($role)">{{ $role?->label() ?? '—' }}</x-badge></td>
                            <td class="{{ $td }} whitespace-nowrap text-muted-foreground">{{ $member->pivot?->created_at?->translatedFormat('j M Y') ?? '—' }}</td>
                            <td class="{{ $td }} text-end sm:pe-6">
                                @can('removeMember', [$this->tenant, $member])
                                    <button type="button" wire:click="remove({{ $member->id }})"
                                        wire:confirm="{{ __('Remove :name from the team?', ['name' => $member->name]) }}"
                                        aria-label="{{ __('Remove :name', ['name' => $member->name]) }}"
                                        class="{{ $rowAction }} text-destructive hover:bg-destructive/10">
                                        <x-icon name="trash" class="size-4" />
                                        {{ __('Remove') }}
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- Invitations table --}}
    <section class="{{ $tableCard }}" aria-labelledby="invitations-heading">
        <div class="px-4 py-4 sm:px-6">
            <h2 id="invitations-heading" class="text-base font-semibold leading-6 text-foreground">{{ __('Pending invitations') }}</h2>
            <p class="text-sm text-muted-foreground">{{ __('People who were invited but have not joined yet.') }}</p>
        </div>

        @if ($this->invitations->isEmpty())
            <div class="flex flex-col items-center border-t border-border px-6 py-12 text-center">
                <span class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary-ink"><x-icon name="envelope-open" class="size-6" /></span>
                <p class="mt-3 font-medium text-foreground">{{ __('No pending invitations.') }}</p>
                <p class="mt-1 text-sm text-muted-foreground">{{ __('Invitations you send appear here until they are accepted.') }}</p>
            </div>
        @else
            <div class="overflow-x-auto border-t border-border">
                <table class="w-full min-w-[40rem]">
                    <thead class="border-b border-border bg-muted/60">
                        <tr>
                            <th scope="col" class="{{ $th }} sm:ps-6">{{ __('Email') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Role') }}</th>
                            <th scope="col" class="{{ $th }}">{{ __('Status') }}</th>
                            <th scope="col" class="{{ $th }} sm:pe-6"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($this->invitations as $invitation)
                            <tr class="transition-colors duration-75 hover:bg-canvas/50" wire:key="invitation-{{ $invitation->id }}">
                                <td class="{{ $td }} font-medium text-foreground sm:ps-6" dir="ltr">{{ $invitation->email }}</td>
                                <td class="{{ $td }}"><x-badge :color="$roleColor($invitation->role)">{{ $invitation->role->label() }}</x-badge></td>
                                <td class="{{ $td }}">
                                    @if ($invitation->isExpired())
                                        <x-badge color="danger" icon="warning">{{ __('Expired') }}</x-badge>
                                    @else
                                        <x-badge color="warning" icon="clock">{{ __('Expires :date', ['date' => $invitation->expires_at->translatedFormat('j M Y')]) }}</x-badge>
                                    @endif
                                </td>
                                <td class="{{ $td }} sm:pe-6">
                                    <div class="flex justify-end gap-1">
                                        @can('inviteAs', [$this->tenant, $invitation->role])
                                            <button type="button" wire:click="resend({{ $invitation->id }})" class="{{ $rowAction }} text-primary-ink hover:bg-primary/10">
                                                <x-icon name="arrow-path" class="size-4" />
                                                {{ __('Resend') }}
                                            </button>
                                        @endcan
                                        <button type="button" wire:click="revoke({{ $invitation->id }})" class="{{ $rowAction }} text-destructive hover:bg-destructive/10">
                                            <x-icon name="close" class="size-4" />
                                            {{ __('Cancel') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>

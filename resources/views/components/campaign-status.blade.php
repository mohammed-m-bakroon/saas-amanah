@props(['status'])

@php
    use App\Domain\Campaigns\Enums\CampaignStatus;

    $color = match ($status) {
        CampaignStatus::Draft => 'gray',
        CampaignStatus::Published => 'success',
        CampaignStatus::Completed => 'primary',
        CampaignStatus::Archived => 'warning',
    };
@endphp
<x-badge :color="$color" {{ $attributes->class('shrink-0') }}>{{ $status->label() }}</x-badge>

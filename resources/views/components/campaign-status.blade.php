@props(['status'])

@php
    use App\Domain\Campaigns\Enums\CampaignStatus;

    $classes = match ($status) {
        CampaignStatus::Draft => 'bg-muted text-foreground',
        CampaignStatus::Published => 'bg-success-bg text-success',
        CampaignStatus::Completed => 'bg-primary/10 text-primary-hover',
        CampaignStatus::Archived => 'border border-border text-muted-foreground',
    };
@endphp
<span {{ $attributes->class(['inline-flex shrink-0 rounded-full px-3 py-1 text-xs font-semibold', $classes]) }}>{{ $status->label() }}</span>

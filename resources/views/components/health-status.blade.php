@props(['status'])
{{-- FR-24: one System health status (App\Domain\Platform\SystemHealth::OK|WARNING|PROBLEM) as a badge. --}}
@php
    use App\Domain\Platform\SystemHealth;

    [$color, $label] = match ($status) {
        SystemHealth::PROBLEM => ['danger', __('Problem')],
        SystemHealth::WARNING => ['warning', __('Check')],
        default => ['success', __('OK')],
    };
@endphp
<x-badge :color="$color" {{ $attributes }}>{{ $label }}</x-badge>

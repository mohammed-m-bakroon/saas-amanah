@props(['values' => [], 'type' => 'area', 'label', 'max' => null])

{{--
    Mini chart for the stat cards (own SVG, no chart package). `type`: area (a soft line with a fading fill)
    or bars. Values are whole numbers, oldest first; it is drawn in currentColor and mirrored in RTL so time
    runs the reading way. `max` fixes the top of the scale (e.g. 100 for percentages); by default it is the
    largest value. The label says what it shows for screen readers.
--}}
@php
    $values = array_values(array_map('intval', $values));
    $count = count($values);
    $max = max(1, (int) ($max ?? 0), ...($values !== [] ? $values : [0]));
    $height = 32;
    $gradientId = 'spark-'.\Illuminate\Support\Str::random(8);

    $point = fn (int $index, int $value): string => round($count > 1 ? $index / ($count - 1) * 100 : 50, 2)
        .','.round($height - 2 - ($value / $max) * ($height - 6), 2);
@endphp
<svg viewBox="0 0 100 {{ $height }}" preserveAspectRatio="none" role="img" aria-label="{{ $label }}"
    {{ $attributes->class('h-12 w-full text-primary-ink rtl:-scale-x-100') }}>
    @if ($count === 0)
        <line x1="0" y1="{{ $height - 2 }}" x2="100" y2="{{ $height - 2 }}" stroke="currentColor" stroke-opacity="0.25" stroke-width="1.5" vector-effect="non-scaling-stroke" />
    @elseif ($type === 'bars')
        {{-- Few values (e.g. one campaign) keep a normal bar width instead of stretching. --}}
        @php($slot = 100 / max($count, 10))
        @foreach ($values as $index => $value)
            @php($barHeight = $value > 0 ? max(3, round($value / $max * ($height - 4), 2)) : 1.5)
            <rect x="{{ round($index * $slot + $slot * 0.2, 2) }}" y="{{ $height - $barHeight }}" width="{{ round($slot * 0.6, 2) }}" height="{{ $barHeight }}" rx="0.8"
                fill="currentColor" @if ($value === 0) fill-opacity="0.2" @endif />
        @endforeach
    @else
        @php($line = collect($values)->map(fn (int $value, int $index): string => $point($index, $value))->implode(' '))
        <defs>
            <linearGradient id="{{ $gradientId }}" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0" stop-color="currentColor" stop-opacity="0.28" />
                <stop offset="1" stop-color="currentColor" stop-opacity="0" />
            </linearGradient>
        </defs>
        <polygon points="0,{{ $height }} {{ $line }} 100,{{ $height }}" fill="url(#{{ $gradientId }})" />
        <polyline points="{{ $line }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
    @endif
</svg>

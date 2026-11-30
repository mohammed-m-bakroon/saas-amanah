@props(['value', 'label'])

{{--
    FR-13 progress bar. `value` is 0–100; `label` names it for screen readers
    ("Donations raised"). The fill grows from the start side, so it follows RTL.
--}}
<div role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $value }}" aria-label="{{ $label }}"
    {{ $attributes->class('h-2.5 w-full overflow-hidden rounded-full bg-muted') }}>
    <div class="h-full rounded-full bg-primary" style="width: {{ max(0, min(100, (int) $value)) }}%"></div>
</div>

@props(['name', 'label', 'type' => 'text'])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-gray-700">{{ $label }}</label>
    <input id="{{ $name }}" type="{{ $type }}"
        {{ $attributes->class([
            'mt-1 block w-full rounded-md border px-3 py-2 shadow-sm focus:outline-none focus:ring-1',
            'border-red-500 focus:ring-red-500' => $errors->has($name),
            'border-gray-300 focus:border-emerald-600 focus:ring-emerald-600' => ! $errors->has($name),
        ]) }}>
    @error($name)
        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
    @enderror
</div>

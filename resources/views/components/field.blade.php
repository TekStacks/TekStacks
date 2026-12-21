@props(['label', 'name', 'type' => 'text', 'hint' => null])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium mb-1">{{ $label }}</label>
    <div class="flex">
        <input
            id="{{ $name }}"
            name="{{ $name }}"
            type="{{ $type }}"
            {{ $attributes->merge(['class' => 'form-input w-full min-w-0 flex-1']) }}
        >
        {{ $slot }}
    </div>
    @if ($hint)
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-xs text-red-500" role="alert">{{ $message }}</p>
    @enderror
</div>

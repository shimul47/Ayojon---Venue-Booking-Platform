{{-- <x-textarea name="description" label="Description" rows="4" placeholder="..." /> --}}
@props(['name', 'label' => null, 'value' => null])

@php
    $key = dot_key($name);
    $id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name));
    $error = $errors->first($key);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-xs font-semibold text-zinc-700">{{ $label }}</label>
    @endif

    <textarea id="{{ $id }}" name="{{ $name }}"
              {{ $attributes->except('id')->merge(['rows' => 3, 'class' => 'block w-full rounded-md border bg-white px-3 py-2.5 text-sm placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 '.($error ? 'border-red-500' : 'border-zinc-300')]) }}>{{ old($key, $value) }}</textarea>

    @if ($error)
        <p class="mt-1 text-xs text-red-600">{{ $error }}</p>
    @endif
</div>

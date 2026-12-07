{{--
    Text-like input with label and validation error.
    <x-input name="email" type="email" label="Email" placeholder="you@example.com" required />
    Keeps the old value after a failed form submit. Works with array names like slots[0][name].
--}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null])

@php
    $key = dot_key($name); // "slots[0][name]" => "slots.0.name" for old() and $errors
    $id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name));
    $error = $errors->first($key);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-xs font-semibold text-zinc-700">{{ $label }}</label>
    @endif

    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($key, $value) }}" @endif
           @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
           {{ $attributes->except('id')->merge(['class' => 'block w-full rounded-md border bg-white px-3 py-2.5 text-sm placeholder:text-zinc-400 focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 disabled:bg-zinc-100 '.($error ? 'border-red-500' : 'border-zinc-300')]) }}>

    @if ($hint && ! $error)
        <p class="mt-1 text-xs text-zinc-500">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600">{{ $error }}</p>
    @endif
</div>

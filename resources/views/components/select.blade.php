{{--
    <x-select name="city_id" label="City" :options="$cities" placeholder="Choose a city" />
    or pass <option> tags in the slot instead of :options.
--}}
@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => null])

@php
    $key = dot_key($name);
    $id = $attributes->get('id', str_replace(['[', ']'], ['_', ''], $name));
    $selected = (string) old($key, $value);
    $error = $errors->first($key);
@endphp

<div>
    @if ($label)
        <label for="{{ $id }}" class="mb-1 block text-xs font-semibold text-zinc-700">{{ $label }}</label>
    @endif

    <select id="{{ $id }}" name="{{ $name }}"
            {{ $attributes->except('id')->merge(['class' => 'block w-full rounded-md border bg-white px-3 py-2.5 text-sm focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 '.($error ? 'border-red-500' : 'border-zinc-300')]) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>

    @if ($error)
        <p class="mt-1 text-xs text-red-600">{{ $error }}</p>
    @endif
</div>

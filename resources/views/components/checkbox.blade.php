{{--
    <x-checkbox name="remember" label="Keep me logged in" />
    <x-checkbox name="amenities[]" value="3" label="Parking" :checked="in_array(3, $selected)" />
    Use type="radio" for radio buttons. For a label with links use <x-slot:label>...</x-slot:label>.
--}}
@props(['name', 'label', 'value' => '1', 'checked' => false, 'type' => 'checkbox'])

@php($error = $type === 'checkbox' ? $errors->first(dot_key($name)) : null)

<div>
    <label class="inline-flex cursor-pointer items-center gap-2 text-sm">
        <input type="{{ $type }}" name="{{ $name }}" value="{{ $value }}" @checked($checked)
               {{ $attributes->merge(['class' => 'h-4 w-4 shrink-0 border-zinc-400 accent-zinc-900 '.($type === 'radio' ? 'rounded-full' : 'rounded')]) }}>
        <span>{{ $label }}</span>
    </label>
    @if ($error)
        <p class="mt-1 text-xs text-red-600">{{ $error }}</p>
    @endif
</div>

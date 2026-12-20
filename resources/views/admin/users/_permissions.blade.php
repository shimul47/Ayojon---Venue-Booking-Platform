{{-- Checkboxes for a moderator's rights. @include('admin.users._permissions', ['granted' => [...keys]]) --}}
@php
    $selected = (array) old('permissions', $granted);
@endphp
<fieldset class="space-y-2">
    <legend class="mb-2 text-xs font-semibold text-zinc-700">What this moderator may do</legend>
    @foreach (App\Models\Permission::ALL as $key => [$label])
        <x-checkbox name="permissions[]" :value="$key" :label="$label" :checked="in_array($key, $selected, true)" />
    @endforeach
    @error('permissions.*') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
</fieldset>

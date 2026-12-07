{{--
    Preset bar under the hero search.
    Customers: preset saved in the database, switched on/off here.
    Visitors: preset kept in this browser by preset.js; the parts marked data-when are shown by it.
    Owners and admins: nothing.
--}}
@php
    $user = auth()->user();
    $chipList = fn (array $chips) => collect($chips)->map(fn ($chip) => '<span class="rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs">'.e($chip).'</span>')->implode(' ');
    $barClasses = 'mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-zinc-200 bg-white px-4 py-3 text-sm';
@endphp

@if ($user?->isCustomer())
    <div class="{{ $barClasses }}">
        @if (! $preset)
            <p class="text-zinc-600">Search for the same kind of venue often? Save it as a preset and see only matching venues.</p>
            <x-button :href="route('preset.edit')" variant="secondary" size="sm">Create preset</x-button>
        @elseif ($presetApplied)
            <div class="flex flex-wrap items-center gap-2">
                <span class="font-semibold">Your preset is on:</span>
                {!! $chipList($presetChips) ?: '<span class="text-zinc-500">no filters</span>' !!}
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('preset.edit') }}" class="underline underline-offset-4">Edit</a>
                <form method="POST" action="{{ route('preset.toggle') }}">
                    @csrf @method('PATCH')
                    <x-button variant="secondary" size="sm">Turn off</x-button>
                </form>
            </div>
        @elseif ($preset->is_active)
            <p class="text-zinc-600">Your preset is paused while you search by hand.</p>
            <x-button :href="route('home')" variant="secondary" size="sm">Back to my preset</x-button>
        @else
            <p class="text-zinc-600">Your preset is off. Showing all venues.</p>
            <div class="flex items-center gap-3">
                <a href="{{ route('preset.edit') }}" class="underline underline-offset-4">Edit</a>
                <form method="POST" action="{{ route('preset.toggle') }}">
                    @csrf @method('PATCH')
                    <x-button size="sm">Turn on</x-button>
                </form>
            </div>
        @endif
    </div>
@elseif (! $user)
    <div data-guest-preset-bar data-home="{{ route('home') }}">
        @if ($presetApplied)
            <div class="{{ $barClasses }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">Your preset is on:</span>
                    {!! $chipList($presetChips) ?: '<span class="text-zinc-500">no filters</span>' !!}
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('preset.edit') }}" class="underline underline-offset-4">Edit</a>
                    <x-button type="button" variant="secondary" size="sm" data-preset-off>Turn off</x-button>
                </div>
            </div>
        @else
            <div data-when="saved" class="{{ $barClasses }}" hidden>
                <p class="text-zinc-600">You have a preset saved in this browser.</p>
                <div class="flex items-center gap-3">
                    <a href="{{ route('preset.edit') }}" class="underline underline-offset-4">Edit</a>
                    <x-button type="button" size="sm" data-preset-on>Turn on</x-button>
                </div>
            </div>
            <div data-when="none" class="{{ $barClasses }}" hidden>
                <p class="text-zinc-600">Search for the same kind of venue often? Save it as a preset and see only matching venues.</p>
                <x-button :href="route('preset.edit')" variant="secondary" size="sm">Create preset</x-button>
            </div>
        @endif
    </div>
@endif

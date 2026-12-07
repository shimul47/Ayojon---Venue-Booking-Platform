{{--
    <x-card title="Amenities">...</x-card>
    <x-card title="Leads"> <x-slot:actions><x-button size="sm">+ Add lead</x-button></x-slot:actions> ... </x-card>
--}}
@props(['title' => null])

<section {{ $attributes->merge(['class' => 'rounded-lg border border-zinc-200 bg-white p-5 sm:p-6']) }}>
    @if ($title || isset($actions))
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            @if ($title)
                <h2 class="text-lg font-semibold">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>

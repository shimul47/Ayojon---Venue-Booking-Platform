{{-- Portal sidebar item. <x-sidebar-link :href="route('owner.dashboard')" :active="request()->routeIs('owner.dashboard')">Dashboard</x-sidebar-link> --}}
@props(['href', 'active' => false])

<a href="{{ $href }}" @if ($active) aria-current="page" @endif
   {{ $attributes->merge(['class' => 'whitespace-nowrap rounded-md px-3 py-2 text-sm '.($active ? 'bg-zinc-900 font-semibold text-white' : 'text-zinc-800 hover:bg-zinc-100')]) }}>
    {{ $slot }}
</a>

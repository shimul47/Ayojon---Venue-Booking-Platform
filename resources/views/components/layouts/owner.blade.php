{{-- Owner portal: <x-layouts.owner title="Dashboard"> ... </x-layouts.owner> --}}
@props(['title' => null])

<x-layouts.portal :title="$title" portal="Owner portal">
    <x-slot:actions>
        <a href="#" class="underline underline-offset-4">Messages</a>
        <a href="#" class="underline underline-offset-4">Notifications</a>
    </x-slot:actions>

    <x-slot:sidebar>
        <x-sidebar-link :href="route('owner.dashboard')" :active="request()->routeIs('owner.dashboard')">Dashboard</x-sidebar-link>
        <x-sidebar-link :href="route('owner.bookings.index')" :active="request()->routeIs('owner.bookings.*')">Bookings</x-sidebar-link>
        <x-sidebar-link :href="route('owner.venues.index')" :active="request()->routeIs('owner.venues.*')">Venues and spaces</x-sidebar-link>
        <x-sidebar-link :href="route('owner.calendar')" :active="request()->routeIs('owner.calendar')">Availability calendar</x-sidebar-link>
        <x-sidebar-link href="#">Messages and leads</x-sidebar-link>
        <x-sidebar-link :href="route('owner.money.index')" :active="request()->routeIs('owner.money.*')">Payouts and commission</x-sidebar-link>
        <x-sidebar-link :href="route('owner.reviews.index')" :active="request()->routeIs('owner.reviews.*')">Reviews</x-sidebar-link>
        <x-sidebar-link :href="route('owner.profile.edit')" :active="request()->routeIs('owner.profile.*')">Business profile</x-sidebar-link>
    </x-slot:sidebar>

    {{ $slot }}
</x-layouts.portal>

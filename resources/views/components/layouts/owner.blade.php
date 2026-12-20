{{-- Owner portal: <x-layouts.owner title="Dashboard"> ... </x-layouts.owner> --}}
@props(['title' => null])
@php
    $unread = App\Models\Conversation::unreadFor(auth()->user());
    $news = auth()->user()->unreadNotifications()->count();
@endphp

<x-layouts.portal :title="$title" portal="Owner portal">
    <x-slot:actions>
        <a href="{{ route('messages.index') }}" class="underline underline-offset-4">Messages <x-count :value="$unread" /></a>
        <a href="{{ route('notifications.index') }}" class="underline underline-offset-4">Notifications <x-count :value="$news" color="red" /></a>
    </x-slot:actions>

    <x-slot:sidebar>
        <x-sidebar-link :href="route('owner.dashboard')" :active="request()->routeIs('owner.dashboard')">Dashboard</x-sidebar-link>
        <x-sidebar-link :href="route('owner.bookings.index')" :active="request()->routeIs('owner.bookings.index', 'owner.bookings.show')">Bookings</x-sidebar-link>
        <x-sidebar-link :href="route('owner.venues.index')" :active="request()->routeIs('owner.venues.*')">Venues and spaces</x-sidebar-link>
        <x-sidebar-link :href="route('owner.calendar')" :active="request()->routeIs('owner.calendar')">Availability calendar</x-sidebar-link>
        <x-sidebar-link :href="route('messages.index')" :active="request()->routeIs('messages.*', 'owner.bookings.message')">Messages <x-count :value="$unread" /></x-sidebar-link>
        <x-sidebar-link :href="route('owner.leads.index')" :active="request()->routeIs('owner.leads.*')">Leads</x-sidebar-link>
        <x-sidebar-link :href="route('owner.money.index')" :active="request()->routeIs('owner.money.*')">Payouts and commission</x-sidebar-link>
        <x-sidebar-link :href="route('owner.reports.index')" :active="request()->routeIs('owner.reports.*')">Reports</x-sidebar-link>
        <x-sidebar-link :href="route('owner.reviews.index')" :active="request()->routeIs('owner.reviews.*')">Reviews</x-sidebar-link>
        <x-sidebar-link :href="route('notifications.index')" :active="request()->routeIs('notifications.*')">Notifications <x-count :value="$news" color="red" /></x-sidebar-link>
        <x-sidebar-link :href="route('owner.profile.edit')" :active="request()->routeIs('owner.profile.*')">Business profile</x-sidebar-link>
    </x-slot:sidebar>

    {{ $slot }}
</x-layouts.portal>

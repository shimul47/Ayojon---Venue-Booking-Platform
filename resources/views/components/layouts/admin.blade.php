{{--
    Admin portal: <x-layouts.admin title="Dashboard"> ... </x-layouts.admin>
    Moderators only see the menu items their permissions allow (super admins see all).
--}}
@props(['title' => null])

<x-layouts.portal :title="$title" portal="Admin portal" dark>
    <x-slot:sidebar>
        <x-sidebar-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')">Dashboard</x-sidebar-link>
        @can('reports.view') <x-sidebar-link :href="route('admin.reports.index')" :active="request()->routeIs('admin.reports.*')">Reports</x-sidebar-link> @endcan
        @can('venues.moderate') <x-sidebar-link :href="route('admin.venues.index')" :active="request()->routeIs('admin.venues.*')">Venue approvals</x-sidebar-link> @endcan
        @can('reviews.moderate') <x-sidebar-link :href="route('admin.reviews.index')" :active="request()->routeIs('admin.reviews.*')">Reviews</x-sidebar-link> @endcan
        @can('users.manage') <x-sidebar-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">{{ auth()->user()->isSuperAdmin() ? 'Users and moderators' : 'Users' }}</x-sidebar-link> @endcan
        @can('bookings.view') <x-sidebar-link :href="route('admin.bookings.index')" :active="request()->routeIs('admin.bookings.*')">All bookings</x-sidebar-link> @endcan
        @can('leads.manage') <x-sidebar-link :href="route('admin.leads.index')" :active="request()->routeIs('admin.leads.*')">Leads</x-sidebar-link> @endcan
        @can('coupons.manage') <x-sidebar-link :href="route('admin.coupons.index')" :active="request()->routeIs('admin.coupons.*')">Coupons</x-sidebar-link> @endcan
        @can('refunds.manage') <x-sidebar-link :href="route('admin.payments.index')" :active="request()->routeIs('admin.payments.*')">Payments and refunds</x-sidebar-link> @endcan
        @can('settings.manage') <x-sidebar-link :href="route('admin.settings.edit')" :active="request()->routeIs('admin.settings.*')">Platform rules</x-sidebar-link> @endcan
        @can('payouts.manage')
            <x-sidebar-link :href="route('admin.payouts.index')" :active="request()->routeIs('admin.payouts.*')">Owner payouts</x-sidebar-link>
            <x-sidebar-link :href="route('admin.commissions.index')" :active="request()->routeIs('admin.commissions.*')">Commission</x-sidebar-link>
        @endcan
        @can('content.manage') <x-sidebar-link :href="route('admin.content.pages')" :active="request()->routeIs('admin.content.*')">Pages and content</x-sidebar-link> @endcan
        @if (auth()->user()->isSuperAdmin()) <x-sidebar-link :href="route('admin.activity')" :active="request()->routeIs('admin.activity')">Activity log</x-sidebar-link> @endif
    </x-slot:sidebar>

    {{ $slot }}
</x-layouts.portal>

{{-- Public site layout: header with main navigation, page content, footer. --}}
@props(['title' => null])

@php
    // "List your venue": owners go to the venue form, everyone else to sign-up with "List my venue" selected.
    $listVenueUrl = auth()->user()?->isOwner() ? route('owner.venues.create') : route('register', ['role' => 'owner']);
    // "My bookings": customers' own bookings; owners see their venues' bookings; admins have no link.
    $bookingsUrl = match (true) {
        (bool) auth()->user()?->isCustomer() => route('bookings.index'),
        (bool) auth()->user()?->isOwner() => route('owner.bookings.index'),
        default => null,
    };
    $unread = auth()->user()?->isCustomer() ? App\Models\Conversation::unreadFor(auth()->user()) : 0;
    $news = auth()->user()?->isCustomer() ? auth()->user()->unreadNotifications()->count() : 0;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="flex min-h-screen flex-col bg-zinc-100 font-sans text-zinc-900 antialiased" @auth data-auth @endauth>
    <header class="border-b border-zinc-200 bg-white">
        <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
            <a href="{{ route('home') }}" class="text-xl font-bold tracking-tight">{{ config('app.name') }}</a>

            <nav class="hidden items-center gap-6 text-sm lg:flex">
                <a href="{{ route('home') }}" class="underline underline-offset-4 hover:text-zinc-600">Browse venues</a>
                <a href="{{ $listVenueUrl }}" class="underline underline-offset-4 hover:text-zinc-600">List your venue</a>
                @auth
                    @if ($bookingsUrl)
                        <a href="{{ $bookingsUrl }}" class="underline underline-offset-4 hover:text-zinc-600">My bookings</a>
                    @endif
                    @if (auth()->user()->isCustomer())
                        <a href="{{ route('messages.index') }}" class="underline underline-offset-4 hover:text-zinc-600">Messages <x-count :value="$unread" /></a>
                        <a href="{{ route('notifications.index') }}" class="underline underline-offset-4 hover:text-zinc-600">Notifications <x-count :value="$news" color="red" /></a>
                        <a href="{{ route('wishlist.index') }}" class="underline underline-offset-4 hover:text-zinc-600">Saved</a>
                    @endif
                @endauth
            </nav>

            <div class="hidden items-center gap-2 lg:flex">
                @auth
                    <x-user-menu />
                @else
                    <x-button :href="route('login')" variant="secondary">Log in</x-button>
                    <x-button :href="route('register')">Sign up</x-button>
                @endauth
            </div>

            {{-- Mobile menu button --}}
            <button type="button" data-toggle="#mobile-menu" aria-expanded="false" aria-controls="mobile-menu"
                    class="rounded-md border border-zinc-300 p-2 lg:hidden" aria-label="Open menu">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>

        {{-- Mobile menu panel --}}
        <nav id="mobile-menu" class="hidden border-t border-zinc-200 px-4 py-3 lg:hidden">
            <div class="flex flex-col gap-3 text-sm">
                <a href="{{ route('home') }}">Browse venues</a>
                <a href="{{ $listVenueUrl }}">List your venue</a>
                @auth
                    @if ($bookingsUrl) <a href="{{ $bookingsUrl }}">My bookings</a> @endif
                    @if (auth()->user()->isCustomer())
                        <a href="{{ route('messages.index') }}">Messages <x-count :value="$unread" /></a>
                        <a href="{{ route('notifications.index') }}">Notifications <x-count :value="$news" color="red" /></a>
                        <a href="{{ route('wishlist.index') }}">Saved venues</a>
                        <a href="{{ route('preset.edit') }}">My preset</a>
                    @endif
                    @if (auth()->user()->isOwner())
                        <a href="{{ route('owner.dashboard') }}">Owner portal</a>
                    @elseif (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}">Admin portal</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="underline underline-offset-4">Log out</button>
                    </form>
                @else
                    <div class="flex gap-2 pt-1">
                        <x-button :href="route('login')" variant="secondary" class="flex-1">Log in</x-button>
                        <x-button :href="route('register')" class="flex-1">Sign up</x-button>
                    </div>
                @endauth
            </div>
        </nav>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">
        <x-flash />
        {{ $slot }}
    </main>

    <footer class="border-t border-zinc-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-5 text-sm sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p class="text-zinc-600">&copy; {{ date('Y') }} {{ config('app.name') }}</p>
            <nav class="flex flex-wrap gap-x-5 gap-y-2">
                @foreach (App\Models\Page::TITLES as $slug => $name)
                    <a href="{{ route('pages.show', $slug) }}" class="underline underline-offset-4">{{ $name }}</a>
                @endforeach
            </nav>
        </div>
    </footer>
</body>
</html>

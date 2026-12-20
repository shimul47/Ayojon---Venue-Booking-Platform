{{--
    Owner and admin portal layout.
    Usage:
      <x-layouts.portal title="Dashboard" portal="Owner portal">
          <x-slot:sidebar> <x-sidebar-link href="..." :active="true">Dashboard</x-sidebar-link> ... </x-slot:sidebar>
          <x-slot:actions> header links, e.g. Messages (2) </x-slot:actions>
          page content
      </x-layouts.portal>
--}}
@props(['title' => null, 'portal' => 'Portal', 'dark' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-zinc-100 font-sans text-zinc-900 antialiased" @auth data-auth @endauth>
    <header class="border-b border-zinc-200 bg-white">
        <div class="flex h-16 items-center justify-between gap-4 px-4 sm:px-6">
            <div class="flex items-center gap-3">
                <a href="{{ route('home') }}" class="text-xl font-bold tracking-tight">{{ config('app.name') }}</a>
                <x-badge :variant="$dark ? 'solid' : 'outline'">{{ $portal }}</x-badge>
            </div>

            <div class="flex items-center gap-4 text-sm">
                @isset($actions)
                    <div class="hidden items-center gap-4 sm:flex">{{ $actions }}</div>
                @endisset
                @auth
                    <x-user-menu />
                @endauth
            </div>
        </div>
    </header>

    <div class="flex flex-col gap-6 px-4 py-6 sm:px-6 lg:flex-row">
        {{-- Sidebar: a scrollable row on small screens, a column on large screens --}}
        <aside class="lg:w-60 lg:shrink-0">
            <nav class="relative flex gap-1 overflow-x-auto rounded-lg border border-zinc-200 bg-white p-2 lg:flex-col lg:p-3">
                {{ $sidebar ?? '' }}
            </nav>
        </aside>

        <main class="min-w-0 flex-1">
            <x-flash />
            {{ $slot }}
        </main>
    </div>
</body>
</html>

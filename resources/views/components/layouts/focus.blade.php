{{-- Minimal layout for single-task pages (log in / sign up, payment): logo + one back link. --}}
@props(['title' => null, 'backHref' => null, 'backLabel' => 'Back to browsing venues'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-zinc-100 font-sans text-zinc-900 antialiased" @auth data-auth @endauth>
    <header class="border-b border-zinc-200 bg-white">
        <div class="flex h-12 items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="text-xl font-bold tracking-tight">{{ config('app.name') }}</a>
            <a href="{{ $backHref ?? route('home') }}" class="text-sm underline underline-offset-4">{{ $backLabel }}</a>
        </div>
    </header>

    <main class="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6 sm:py-10">
        <x-flash />
        {{ $slot }}
    </main>
</body>
</html>

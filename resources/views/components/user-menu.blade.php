{{-- Avatar + name that opens a small menu with links and "Log out". Extra links go in the slot. --}}
@php($user = auth()->user())

<div class="relative">
    <button type="button" data-toggle="#user-menu" data-close-outside aria-expanded="false" aria-haspopup="true"
            class="rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-zinc-900">
        <x-avatar :user="$user" show-name />
    </button>

    <div id="user-menu" class="absolute right-0 z-20 mt-2 hidden w-56 rounded-md border border-zinc-200 bg-white py-1 text-sm shadow-lg">
        <div class="border-b border-zinc-100 px-4 py-2">
            <p class="font-semibold">{{ $user->name }}</p>
            <p class="truncate text-xs text-zinc-500">{{ $user->role->label() }}</p>
        </div>

        @if ($user->isCustomer())
            <a href="{{ route('wishlist.index') }}" class="block px-4 py-2 hover:bg-zinc-100">Saved venues</a>
            <a href="{{ route('preset.edit') }}" class="block px-4 py-2 hover:bg-zinc-100">My preset</a>
        @elseif ($user->isOwner())
            <a href="{{ route('owner.dashboard') }}" class="block px-4 py-2 hover:bg-zinc-100">Owner portal</a>
        @elseif ($user->isAdmin())
            <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 hover:bg-zinc-100">Admin portal</a>
        @endif
        {{ $slot }}

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="block w-full px-4 py-2 text-left hover:bg-zinc-100">Log out</button>
        </form>
    </div>
</div>

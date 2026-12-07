{{-- Round avatar with the user's initial (or photo), optionally followed by the name. --}}
@props(['user', 'showName' => false])

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2 text-sm']) }}>
    @if ($user->avatar)
        <img src="{{ $user->avatar }}" alt="" class="h-9 w-9 rounded-full object-cover">
    @else
        <span class="flex h-9 w-9 items-center justify-center rounded-full bg-zinc-200 font-semibold">{{ $user->initials }}</span>
    @endif
    @if ($showName)
        <span class="hidden sm:inline">{{ $user->name }}</span>
    @endif
</span>

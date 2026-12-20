{{-- News about bookings, reviews and money, for customers and owners. --}}
<x-dynamic-component :component="$isOwner ? 'layouts.owner' : 'layouts.public'" title="Notifications">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold {{ $isOwner ? 'sm:text-3xl' : '' }}">Notifications</h1>
        @if ($notifications->contains(fn ($n) => $n->unread()))
            <form method="POST" action="{{ route('notifications.read') }}">
                @csrf
                <x-button variant="secondary" size="sm">Mark all as read</x-button>
            </form>
        @endif
    </div>

    <x-card>
        <div class="-my-2 divide-y divide-zinc-200">
            @forelse ($notifications as $notification)
                <a href="{{ route('notifications.open', $notification->id) }}" class="flex items-start justify-between gap-4 py-4 text-sm hover:bg-zinc-50">
                    <span class="min-w-0 break-words {{ $notification->unread() ? 'font-semibold' : 'text-zinc-600' }}">
                        {{ $notification->data['message'] ?? 'Something changed.' }}
                        <span class="block text-xs font-normal text-zinc-500">{{ $notification->created_at->format('j M Y, g:i A') }}</span>
                    </span>
                    @if ($notification->unread()) <x-badge variant="solid">New</x-badge> @endif
                </a>
            @empty
                <p class="py-2 text-sm text-zinc-600">Nothing yet. News about your bookings appears here and in your email.</p>
            @endforelse
        </div>
    </x-card>
    <div class="mt-4">{{ $notifications->links() }}</div>
</x-dynamic-component>

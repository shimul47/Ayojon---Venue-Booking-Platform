{{-- News about bookings, reviews and money, for customers and owners. The colour says what kind of news it is. --}}
@php
    $kinds = [
        'requested' => ['warning', 'New request'], 'approved' => ['success', 'Approved'], 'confirmed' => ['success', 'Confirmed'],
        'rejected' => ['danger', 'Rejected'], 'cancelled' => ['danger', 'Cancelled'], 'expired' => ['muted', 'Expired'],
        'refunded' => ['info', 'Refund'], 'money' => ['success', 'Money'],
        'review_posted' => ['accent', 'Review'], 'review_replied' => ['accent', 'Review'], 'review_kept' => ['accent', 'Review'],
        'review_report_accepted' => ['accent', 'Review'], 'review_removed' => ['danger', 'Review removed'],
    ];
@endphp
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
        <div class="-mx-2 -my-2 divide-y divide-zinc-200">
            @forelse ($notifications as $notification)
                @php([$color, $kind] = $kinds[$notification->data['event'] ?? ''] ?? ['outline', 'News'])
                <a href="{{ route('notifications.open', $notification->id) }}" class="flex items-start justify-between gap-4 border-l-4 px-3 py-4 text-sm {{ $notification->unread() ? 'border-l-red-500 bg-red-50/60 hover:bg-red-50' : 'border-l-transparent hover:bg-zinc-50' }}">
                    <span class="min-w-0 break-words {{ $notification->unread() ? 'font-semibold' : 'text-zinc-600' }}">
                        <x-badge :variant="$color" class="mb-1">{{ $kind }}</x-badge><br>
                        {{ $notification->data['message'] ?? 'Something changed.' }}
                        <span class="block text-xs font-normal text-zinc-500">{{ $notification->created_at->format('j M Y, g:i A') }}</span>
                    </span>
                    @if ($notification->unread()) <span class="shrink-0 rounded-full bg-red-600 px-2 py-0.5 text-xs font-bold text-white">New</span> @endif
                </a>
            @empty
                <p class="px-2 py-2 text-sm text-zinc-600">Nothing yet. News about your bookings appears here and in your email.</p>
            @endforelse
        </div>
    </x-card>
    <div class="mt-4">{{ $notifications->links() }}</div>
</x-dynamic-component>

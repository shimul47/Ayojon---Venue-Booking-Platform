{{-- The message bubbles; also sent on their own to resources/js/ui/chat.js. --}}
@foreach ($messages as $message)
    @php($mine = $message->from_customer !== $isOwner)
    <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
        <div class="max-w-[85%] rounded-lg px-4 py-2 text-sm sm:max-w-[70%] {{ $mine ? 'bg-zinc-900 text-white' : 'bg-zinc-100' }}">
            @if ($message->booking)
                <a href="{{ route($isOwner ? 'owner.bookings.show' : 'bookings.show', $message->booking) }}" class="block text-xs underline underline-offset-4">About {{ $message->booking->booking_code }}</a>
            @endif
            <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
            <p class="mt-1 text-xs {{ $mine ? 'text-zinc-300' : 'text-zinc-500' }}">{{ $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->format('j M Y, g:i A') }}</p>
        </div>
    </div>
@endforeach

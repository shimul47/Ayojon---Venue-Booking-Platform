{{-- The message bubbles; also sent on their own to resources/js/ui/chat.js. $seen: the last message this person had read before. --}}
@foreach ($messages as $message)
    @php
        $mine = $message->from_customer !== $isOwner;
        $isNew = ! $mine && $message->id > $seen;
    @endphp
    @if ($isNew && ($divider ?? false) && ! ($dividerShown ?? false))
        @php($dividerShown = true)
        <p class="flex items-center gap-3 text-xs font-semibold text-blue-700 before:h-px before:flex-1 before:bg-blue-300 after:h-px after:flex-1 after:bg-blue-300">New messages</p>
    @endif
    <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
        <div class="max-w-[85%] rounded-lg px-4 py-2 text-sm sm:max-w-[70%] {{ $mine ? 'bg-blue-700 text-white' : ($isNew ? 'border border-blue-300 bg-blue-50' : 'border border-zinc-200 bg-zinc-100') }}">
            @if ($message->booking)
                <a href="{{ route($isOwner ? 'owner.bookings.show' : 'bookings.show', $message->booking) }}" class="block text-xs underline underline-offset-4">About {{ $message->booking->booking_code }}</a>
            @endif
            <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
            <p class="mt-1 text-xs {{ $mine ? 'text-blue-100' : 'text-zinc-600' }}">{{ $message->created_at->isToday() ? $message->created_at->format('g:i A') : $message->created_at->format('j M Y, g:i A') }}</p>
        </div>
    </div>
@endforeach

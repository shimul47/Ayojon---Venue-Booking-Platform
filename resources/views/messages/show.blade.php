{{-- One conversation. Also shown before the first message exists ($conversation->exists is false). --}}
@php
    $owner = $conversation->venue->owner;
    $other = $isOwner ? $conversation->customer->name : ($owner?->ownerProfile?->business_name ?? $owner?->name ?? 'the owner');
@endphp

<x-dynamic-component :component="$isOwner ? 'layouts.owner' : 'layouts.public'" :title="'Messages with '.$other">
    <a href="{{ route('messages.index') }}" class="text-sm underline underline-offset-4">&larr; Messages</a>

    <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $other }}</h1>
            <p class="text-sm text-zinc-600">
                @if ($conversation->venue->isPubliclyVisible())
                    <a href="{{ route('venues.show', $conversation->venue) }}" class="underline underline-offset-4">{{ $conversation->venue->name }}</a>
                @else
                    {{ $conversation->venue->name }}
                @endif
            </p>
        </div>
        @if ($isOwner && $conversation->lead)
            <div class="flex items-center gap-3">
                <x-badge :variant="$conversation->lead->status->badge()">{{ $conversation->lead->status->label() }}</x-badge>
                <x-button :href="route('owner.leads.show', $conversation->lead)" variant="secondary" size="sm">Open lead</x-button>
            </div>
        @endif
    </div>

    <x-card class="mt-4 max-w-4xl">
        @if ($older)
            <p class="mb-3 text-center text-sm"><a href="{{ route('messages.show', ['conversation' => $conversation, 'before' => $older]) }}" class="underline underline-offset-4">Older messages</a></p>
        @endif

        @if ($messages->isEmpty())
            <p class="text-sm text-zinc-600">{{ $isOwner ? 'Write to '.$other.'.' : 'Ask about dates, prices, food or anything else.' }}</p>
        @else
            <div class="max-h-[32rem] space-y-3 overflow-y-auto" tabindex="0" role="log" aria-label="Messages"
                 @unless ($before) data-chat="{{ route('messages.show', $conversation, false) }}" data-last="{{ $messages->last()->id }}" @endunless>
                @include('messages._messages', ['divider' => true])
            </div>
        @endif

        @if ($before)
            <p class="mt-4 text-center text-sm"><a href="{{ route('messages.show', $conversation) }}" class="underline underline-offset-4">Back to the newest messages</a></p>
        @else
            <form method="POST" action="{{ $action }}" class="mt-4 space-y-3 border-t border-zinc-200 pt-4" data-chat-form>
                @csrf
                <x-textarea name="body" label="Your message" rows="2" maxlength="2000" enterkeyhint="send" aria-describedby="enter-hint" required />
                <p id="enter-hint" class="!mt-1 text-xs text-zinc-500">Press Enter to send, Shift + Enter for a new line.</p>
                <p data-chat-error role="alert" class="hidden text-sm text-red-700"></p>
                <div class="flex flex-wrap items-end justify-between gap-3">
                    @if ($bookings->isNotEmpty())
                        <div class="w-full sm:w-72">
                            <x-select name="booking_id" label="About a booking (optional)" placeholder="No booking" :value="$bookingId"
                                      :options="$bookings->mapWithKeys(fn ($b) => [$b->id => $b->booking_code.', '.$b->booking_date->format('j M Y')])" />
                        </div>
                    @endif
                    <x-button>Send</x-button>
                </div>
            </form>
        @endif
    </x-card>
</x-dynamic-component>

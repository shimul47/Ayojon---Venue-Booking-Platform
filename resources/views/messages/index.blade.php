{{-- All conversations of a customer or an owner, newest first. --}}
<x-dynamic-component :component="$isOwner ? 'layouts.owner' : 'layouts.public'" title="Messages">
    <h1 class="mb-6 text-2xl font-bold {{ $isOwner ? 'sm:text-3xl' : '' }}">Messages</h1>

    <x-card>
        <div class="-my-2 divide-y divide-zinc-200">
            @forelse ($conversations as $conversation)
                @php($last = $conversation->latestMessage)
                <a href="{{ route('messages.show', $conversation) }}" class="flex items-center gap-4 py-4 hover:bg-zinc-50">
                    <div class="min-w-0 flex-1 text-sm">
                        <p class="{{ $conversation->unread ? 'font-bold' : 'font-semibold' }}">
                            {{ $isOwner ? $conversation->customer->name : $conversation->venue->name }}
                            @if ($isOwner) <span class="font-normal text-zinc-500">· {{ $conversation->venue->name }}</span> @endif
                        </p>
                        <p class="truncate {{ $conversation->unread ? 'font-semibold' : 'text-zinc-600' }}">
                            {{ $last->from_customer !== $isOwner ? 'You: ' : '' }}{{ $last->body }}
                        </p>
                    </div>
                    <div class="shrink-0 text-right text-xs text-zinc-500">
                        {{ $conversation->last_message_at->isToday() ? $conversation->last_message_at->format('g:i A') : $conversation->last_message_at->format('j M Y') }}
                        @if ($conversation->unread)
                            <span class="mt-1 block"><x-badge variant="solid">{{ $conversation->unread }} new</x-badge></span>
                        @endif
                    </div>
                </a>
            @empty
                <p class="py-2 text-sm text-zinc-600">{{ $isOwner ? 'No messages yet. Customers can write to you from your venue page.' : 'No messages yet. Open a venue to ask its owner something.' }}</p>
            @endforelse
        </div>
    </x-card>
    <div class="mt-4">{{ $conversations->links() }}</div>
</x-dynamic-component>

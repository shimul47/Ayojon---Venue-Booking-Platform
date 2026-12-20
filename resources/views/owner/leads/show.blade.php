{{-- Owner: one lead. --}}
<x-layouts.owner :title="'Lead: '.$lead->conversation->customer->name">
    <a href="{{ route('owner.leads.index') }}" class="text-sm underline underline-offset-4">&larr; Leads</a>
    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $lead->conversation->customer->name }}</h1>
        <x-badge :variant="$lead->status->badge()">{{ $lead->status->label() }}</x-badge>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <x-card title="Conversation" class="self-start">
            <p class="text-sm text-zinc-600">About {{ $lead->conversation->venue->name }}, since {{ $lead->created_at->format('j M Y') }}.</p>
            @if ($last = $lead->conversation->latestMessage)
                <blockquote class="mt-3 border-l-2 border-zinc-300 pl-3 text-sm">
                    <p class="text-xs font-semibold text-zinc-500">{{ $last->from_customer ? 'Customer' : 'You' }}, {{ $last->created_at->format('j M Y, g:i A') }}</p>
                    <p class="whitespace-pre-line break-words">{{ Str::limit($last->body, 400) }}</p>
                </blockquote>
            @endif
            @if ($lead->lost_reason) <p class="mt-3 text-sm"><span class="font-semibold">Lost:</span> {{ $lead->lost_reason }}</p> @endif
            <x-button :href="route('messages.show', $lead->conversation)" class="mt-4">Open chat</x-button>
        </x-card>
        <aside class="space-y-4">
            <x-lead-form :lead="$lead" :update="route('owner.leads.update', $lead)" :note="route('owner.leads.note', $lead)" />
        </aside>
    </div>
</x-layouts.owner>

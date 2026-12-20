{{-- Admin: how owners handle the customers who wrote to them. Read only, without the chats. --}}
@use('App\Enums\LeadStatus')

<x-layouts.admin title="Owners' leads">
    <a href="{{ route('admin.leads.index') }}" class="text-sm underline underline-offset-4">&larr; Leads</a>
    <h1 class="mb-6 mt-2 text-2xl font-bold">Owners' leads</h1>

    <x-card>
        <x-tabs :tabs="['' => 'All', ...LeadStatus::options()]" :counts="['' => $counts->sum(), ...$counts->all()]" :current="$status?->value ?? ''"
                :url="fn ($key) => route('admin.leads.owners', array_filter(['status' => $key]))" label="Lead status" />
        <div class="divide-y divide-zinc-200">
            @forelse ($leads as $lead)
                <div class="py-4 text-sm">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="font-semibold">{{ $lead->conversation->customer->name }}</span>
                        <x-badge :variant="$lead->status->badge()">{{ $lead->status->label() }}</x-badge>
                        <span class="text-zinc-600">{{ $lead->conversation->venue->name }} · {{ $lead->conversation->venue->owner?->ownerProfile?->business_name ?? $lead->conversation->venue->owner?->name }}</span>
                    </div>
                    <p class="mt-1 text-xs text-zinc-500">
                        Since {{ $lead->created_at->format('j M Y') }}, last message {{ $lead->conversation->last_message_at?->format('j M Y') }}
                        @if ($lead->follow_up_on) · follow up {{ $lead->follow_up_on->format('j M Y') }} @endif
                        @if ($lead->lost_reason) · {{ $lead->lost_reason }} @endif
                    </p>
                    @foreach ($lead->notes as $note)
                        <p class="mt-2 border-l-2 border-zinc-300 pl-3 text-zinc-700">{{ $note->body }} <span class="text-xs text-zinc-500">{{ $note->created_at->format('j M Y') }}</span></p>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-zinc-600">Nothing here.</p>
            @endforelse
        </div>
        <div class="mt-4">{{ $leads->links() }}</div>
    </x-card>
</x-layouts.admin>

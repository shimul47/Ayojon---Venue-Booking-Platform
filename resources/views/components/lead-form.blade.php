{{--
    Status, follow-up date and private notes of a lead. Extra fields go in the slot.
    <x-lead-form :lead="$lead" :update="route(...)" :note="route(...)" />
--}}
@props(['lead', 'update', 'note'])

<x-card title="Status">
    <form method="POST" action="{{ $update }}" class="space-y-3">
        @csrf
        @method('PUT')
        <x-select name="status" label="Status" :options="App\Enums\LeadStatus::options()" :value="$lead->status->value" />
        <div data-show-when="status=lost">
            <x-input name="lost_reason" label="Why is it lost?" :value="$lead->lost_reason" maxlength="255" required />
        </div>
        <x-input name="follow_up_on" type="date" label="Follow up on (optional)" :value="$lead->follow_up_on?->toDateString()" />
        {{ $slot }}
        <x-button class="w-full">Save</x-button>
    </form>
</x-card>

<x-card title="Private notes">
    @if ($lead instanceof App\Models\Lead)
        <p class="mb-3 text-xs text-zinc-600">The customer never sees these. Ayojon's team can.</p>
    @endif
    <form method="POST" action="{{ $note }}" class="space-y-3">
        @csrf
        <x-textarea name="note" label="New note" rows="3" maxlength="2000" required />
        <x-button variant="secondary" class="w-full">Add note</x-button>
    </form>
    @if ($lead->notes->isNotEmpty())
        <ul class="mt-4 divide-y divide-zinc-200 text-sm">
            @foreach ($lead->notes as $entry)
                <li class="py-3">
                    <p class="whitespace-pre-line break-words">{{ $entry->body }}</p>
                    <p class="mt-1 text-xs text-zinc-500">{{ $entry->author?->name ?? 'Deleted user' }}, {{ $entry->created_at->format('j M Y, g:i A') }}</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-card>

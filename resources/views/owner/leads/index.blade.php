{{-- Owner: customers who asked but haven't booked. --}}
<x-layouts.owner title="Leads">
    <h1 class="text-2xl font-bold sm:text-3xl">Leads</h1>
    <p class="mb-6 mt-1 text-sm text-zinc-600">Customers who wrote to you but haven't booked yet. A lead is converted automatically when the booking is confirmed.</p>

    <x-card>
        <x-tabs :tabs="['open' => 'Open', 'due' => 'Follow up now', 'converted' => 'Converted', 'lost' => 'Lost']" :counts="$counts" :current="$tab"
                :url="fn ($key) => route('owner.leads.index', ['tab' => $key])" label="Leads" />
        @if ($leads->isEmpty())
            <p class="text-sm text-zinc-600">Nothing here.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Customer</th>
                            <th class="px-3 py-2 font-semibold">Last message</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 font-semibold">Follow up</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($leads as $lead)
                            <tr class="align-top">
                                <td class="px-3 py-3"><span class="font-semibold">{{ $lead->conversation->customer->name }}</span><span class="block text-xs text-zinc-500">{{ $lead->conversation->venue->name }}</span></td>
                                <td class="px-3 py-3 text-zinc-600">{{ Str::limit($lead->conversation->latestMessage?->body, 60) }}<span class="block text-xs text-zinc-500">{{ $lead->conversation->last_message_at?->format('j M Y') }}</span></td>
                                <td class="px-3 py-3"><x-badge :variant="$lead->status->badge()">{{ $lead->status->label() }}</x-badge></td>
                                <td class="px-3 py-3 {{ $lead->isFollowUpDue() ? 'font-semibold text-red-700' : '' }}">{{ $lead->follow_up_on?->format('j M Y') ?? '–' }}</td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('owner.leads.show', $lead)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $leads->links() }}</div>
        @endif
    </x-card>
</x-layouts.owner>

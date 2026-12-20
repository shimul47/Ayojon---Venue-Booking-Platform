{{-- Admin: venue businesses without a published venue. --}}
<x-layouts.admin title="Leads">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">Leads</h1>
            <p class="mt-1 text-sm text-zinc-600">Venue businesses that have no published venue yet. See also the <a href="{{ route('admin.leads.owners') }}" class="underline underline-offset-4">owners' own leads</a>.</p>
        </div>
        <x-button :href="route('admin.leads.create')">Add lead</x-button>
    </div>

    <x-card>
        <x-tabs :tabs="['open' => 'Open', 'mine' => 'Mine', 'due' => 'Follow up now', 'converted' => 'Converted', 'lost' => 'Lost']" :counts="$counts" :current="$tab"
                :url="fn ($key) => route('admin.leads.index', ['tab' => $key])" label="Leads" />
        @if ($prospects->isEmpty())
            <p class="text-sm text-zinc-600">Nothing here.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Business</th>
                            <th class="px-3 py-2 font-semibold">Contact</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 font-semibold">Assigned to</th>
                            <th class="px-3 py-2 font-semibold">Follow up</th>
                            <th class="px-3 py-2"><span class="sr-only">Open</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($prospects as $prospect)
                            @php($contact = $prospect->contact())
                            <tr class="align-top">
                                <td class="px-3 py-3"><span class="font-semibold">{{ $prospect->name() }}</span><span class="block text-xs text-zinc-500">{{ $prospect->user ? 'Signed up' : 'Contacted us' }} {{ $prospect->created_at->format('j M Y') }}</span></td>
                                <td class="px-3 py-3">{{ $contact['name'] }}<span class="block break-all text-xs text-zinc-500">{{ $contact['phone'] ?? $contact['email'] }}</span></td>
                                <td class="px-3 py-3"><x-badge :variant="$prospect->status->badge()">{{ $prospect->status->label() }}</x-badge></td>
                                <td class="px-3 py-3">{{ $prospect->assignee?->name ?? 'Nobody' }}</td>
                                <td class="px-3 py-3 {{ $prospect->isFollowUpDue() ? 'font-semibold text-red-700' : '' }}">{{ $prospect->follow_up_on?->format('j M Y') ?? '–' }}</td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.leads.show', $prospect)" variant="secondary" size="sm">Open</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $prospects->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>

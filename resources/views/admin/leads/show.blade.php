{{-- Admin: one venue business. --}}
@php
    $contact = $prospect->contact();
@endphp

<x-layouts.admin :title="'Lead: '.$prospect->name()">
    <a href="{{ route('admin.leads.index') }}" class="text-sm underline underline-offset-4">&larr; Leads</a>
    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $prospect->name() }}</h1>
        <x-badge :variant="$prospect->status->badge()">{{ $prospect->status->label() }}</x-badge>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[1fr_22rem]">
        <x-card title="Contact" class="self-start">
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs font-semibold text-zinc-500">Person</dt><dd>{{ $contact['name'] ?? '—' }}</dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">City</dt><dd>{{ $prospect->city?->name ?? '—' }}</dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">Phone</dt><dd>@if ($contact['phone']) <a href="tel:{{ $contact['phone'] }}" class="underline underline-offset-4">{{ $contact['phone'] }}</a> @else — @endif</dd></div>
                <div><dt class="text-xs font-semibold text-zinc-500">Email</dt><dd class="break-all">@if ($contact['email']) <a href="mailto:{{ $contact['email'] }}" class="underline underline-offset-4">{{ $contact['email'] }}</a> @else — @endif</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Where from</dt><dd>{{ $prospect->user ? 'Signed up as a venue owner' : 'Contacted us' }}, {{ $prospect->created_at->format('j M Y') }}</dd></div>
                @if ($prospect->lost_reason) <div class="sm:col-span-2"><dt class="text-xs font-semibold text-zinc-500">Lost because</dt><dd>{{ $prospect->lost_reason }}</dd></div> @endif
            </dl>
            @if ($prospect->user)
                <h3 class="mt-5 text-sm font-semibold">Venues</h3>
                <ul class="mt-1 text-sm">
                    @forelse ($prospect->user->venues as $venue)
                        <li class="flex items-center gap-2 py-1">{{ $venue->name }} <x-badge>{{ $venue->status->label() }}</x-badge></li>
                    @empty
                        <li class="text-zinc-600">No venue added yet.</li>
                    @endforelse
                </ul>
            @endif
        </x-card>
        <aside class="space-y-4">
            <x-lead-form :lead="$prospect" :update="route('admin.leads.update', $prospect)" :note="route('admin.leads.note', $prospect)">
                <x-select name="assigned_to" label="Assigned to" :options="$team" :value="$prospect->assigned_to" placeholder="Nobody" />
            </x-lead-form>
        </aside>
    </div>
</x-layouts.admin>

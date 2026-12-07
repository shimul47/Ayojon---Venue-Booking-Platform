{{-- Wireframe 12 (top): venues waiting for approval, with tabs per status. --}}
@php
    $tabs = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'suspended' => 'Suspended'];
@endphp

<x-layouts.admin title="Venue approvals">
    <h1 class="mb-6 text-2xl font-bold sm:text-3xl">Moderation</h1>

    <x-card class="p-0 sm:p-0">
        <div class="px-5 pt-5 sm:px-6 sm:pt-6">
            <h2 class="text-lg font-semibold">Venues</h2>

            <nav class="mt-3 flex gap-1 overflow-x-auto border-b border-zinc-200 text-sm" aria-label="Venue status">
                @foreach ($tabs as $key => $label)
                    <a href="{{ route('admin.venues.index', ['status' => $key]) }}"
                       @if ($tab === $key) aria-current="page" @endif
                       class="-mb-px whitespace-nowrap border-b-2 px-3 py-2 {{ $tab === $key ? 'border-zinc-900 font-semibold' : 'border-transparent text-zinc-600 hover:text-zinc-900' }}">
                        {{ $label }} ({{ $counts[$key] ?? 0 }})
                    </a>
                @endforeach
            </nav>
        </div>

        <div class="divide-y divide-zinc-200">
            @forelse ($venues as $venue)
                <article class="grid gap-4 p-5 sm:px-6 lg:grid-cols-[11rem_1fr_20rem]">
                    <a href="{{ route('admin.venues.show', $venue) }}" class="relative block aspect-[4/3] overflow-hidden rounded-md bg-zinc-200">
                        @if ($venue->cover)
                            <img src="{{ $venue->cover->url() }}" alt="" class="h-full w-full object-cover">
                        @endif
                        <span class="absolute inset-x-0 bottom-0 bg-black/50 px-2 py-1 text-center text-xs text-white">
                            {{ $venue->photos_count }} {{ Str::plural('photo', $venue->photos_count) }}
                        </span>
                    </a>

                    <div class="min-w-0 text-sm">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold">{{ $venue->name }}</h3>
                            @if ($tab === 'pending')
                                @if ($venue->was_approved_before)
                                    <x-badge variant="muted">Edited</x-badge>
                                @else
                                    <x-badge variant="dashed">New venue</x-badge>
                                @endif
                            @endif
                        </div>

                        @php
                            $min = $venue->spaces->min('capacity_min');
                            $max = $venue->spaces->max('capacity_max');
                        @endphp
                        <p class="mt-1 text-zinc-600">
                            {{ collect([$venue->area, $venue->city->name])->filter()->implode(', ') }} · {{ $venue->category->name }} ·
                            {{ $venue->spaces_count }} {{ Str::plural('space', $venue->spaces_count) }}@if ($venue->spaces_count) ({{ $min }}–{{ $max }} guests)@endif
                        </p>
                        <p class="mt-1 text-zinc-600">
                            Owner: {{ $venue->owner->ownerProfile?->business_name ?? $venue->owner->name }} ·
                            @if ($venue->owner->ownerProfile?->isVerified())
                                owner verified
                            @else
                                <span class="font-semibold text-zinc-900">owner not verified</span>
                            @endif
                            ·
                            {{ $tab === 'pending' ? 'submitted' : 'reviewed' }} {{ ($tab === 'pending' ? $venue->updated_at : $venue->reviewed_at)?->diffForHumans() }}
                        </p>
                        @if ($tab === 'pending' && $venue->photos_count < 5)
                            <p class="mt-1 text-zinc-600">Only {{ $venue->photos_count }} {{ Str::plural('photo', $venue->photos_count) }}; at least 5 are recommended.</p>
                        @endif
                    </div>

                    @include('admin.venues._actions')
                </article>
            @empty
                <p class="p-6 text-sm text-zinc-600">No {{ strtolower($tabs[$tab]) }} venues.</p>
            @endforelse
        </div>

        @if ($venues->hasPages())
            <div class="border-t border-zinc-200 p-4">{{ $venues->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>

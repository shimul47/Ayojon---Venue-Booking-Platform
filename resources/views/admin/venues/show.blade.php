{{-- Admin preview of a venue: everything the owner entered, plus the moderation buttons and history. --}}
<x-layouts.admin :title="'Preview: '.$venue->name">
    <a href="{{ route('admin.venues.index', ['status' => $venue->status->value]) }}" class="text-sm underline underline-offset-4">&larr; Venue approvals</a>

    <div class="mb-6 mt-2 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold sm:text-3xl">{{ $venue->name }}</h1>
                <x-badge :variant="$venue->status->badge()">{{ $venue->status->label() }}</x-badge>
            </div>
            <p class="mt-1 text-sm text-zinc-600">
                {{ collect([$venue->area, $venue->city->name])->filter()->implode(', ') }} · {{ $venue->category->name }} ·
                {{ $venue->spaces->count() }} {{ Str::plural('space', $venue->spaces->count()) }}
            </p>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-4">
            <x-card title="Photos and video ({{ $venue->media->count() }})">
                @if ($venue->media->isEmpty())
                    <p class="text-sm text-zinc-600">No photos uploaded.</p>
                @else
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($venue->media as $media)
                            <a href="{{ $media->url() }}" target="_blank" rel="noopener" class="relative block aspect-[4/3] overflow-hidden rounded-md bg-zinc-200">
                                @if ($media->isVideo())
                                    <video src="{{ $media->url() }}" class="h-full w-full object-cover" muted preload="metadata"></video>
                                @else
                                    <img src="{{ $media->url() }}" alt="{{ $media->caption }}" class="h-full w-full object-cover" loading="lazy">
                                @endif
                                @if ($media->is_cover) <x-badge variant="solid" class="absolute left-2 top-2">Cover</x-badge> @endif
                                @if ($media->caption || $media->space)
                                    <span class="absolute inset-x-0 bottom-0 bg-black/50 px-2 py-1 text-xs text-white">{{ $media->caption ?? $media->space->name }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </x-card>

            <x-card title="About this venue">
                <p class="whitespace-pre-line text-sm text-zinc-700">{{ $venue->description ?: 'No description.' }}</p>
                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-zinc-500">Address</dt><dd>{{ $venue->address }}, {{ $venue->city->name }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Contact</dt><dd>{{ collect([$venue->contact_phone, $venue->contact_email])->filter()->implode(' · ') ?: '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card title="Amenities">
                <div class="flex flex-wrap gap-2">
                    @forelse ($venue->amenities as $amenity)
                        <x-badge>{{ $amenity->name }}</x-badge>
                    @empty
                        <p class="text-sm text-zinc-600">None selected.</p>
                    @endforelse
                </div>
            </x-card>

            <x-card title="Spaces and prices">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-left text-sm">
                        <thead class="bg-zinc-50 text-xs text-zinc-600">
                            <tr>
                                <th class="px-3 py-2 font-semibold">Space</th>
                                <th class="px-3 py-2 font-semibold">Guests</th>
                                <th class="px-3 py-2 font-semibold">Booked by</th>
                                <th class="px-3 py-2 font-semibold">Price</th>
                                <th class="px-3 py-2 font-semibold">Weekend ({{ App\Support\Settings::weekendLabel() }})</th>
                                <th class="px-3 py-2 font-semibold">Down payment</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200">
                            @foreach ($venue->spaces as $space)
                                <tr class="{{ $space->is_active ? '' : 'text-zinc-400' }}">
                                    <td class="px-3 py-3 font-semibold">{{ $space->name }} @unless ($space->is_active) (inactive) @endunless</td>
                                    <td class="px-3 py-3">{{ $space->capacityLabel() }}</td>
                                    <td class="px-3 py-3">{{ $space->bookedByLabel() }}</td>
                                    <td class="px-3 py-3">{{ $space->priceLabel() }}</td>
                                    <td class="px-3 py-3">{{ $space->priceLabel(weekend: true) }}</td>
                                    <td class="px-3 py-3">{{ $space->downPaymentLabel() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card title="House rules">
                <p class="whitespace-pre-line text-sm text-zinc-700">{{ $venue->house_rules ?: 'No house rules.' }}</p>
            </x-card>
        </div>

        <aside class="space-y-4">
            <x-card title="Decision">
                @include('admin.venues._actions', ['hidePreview' => true])
            </x-card>

            <x-card title="Owner">
                @php($profile = $venue->owner->ownerProfile)
                <dl class="space-y-2 text-sm">
                    <div><dt class="text-xs font-semibold text-zinc-500">Business</dt><dd>{{ $profile?->business_name ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Account</dt><dd>{{ $venue->owner->name }} · {{ $venue->owner->email }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Phone</dt><dd>{{ $profile?->business_phone ?? $venue->owner->phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs font-semibold text-zinc-500">Verified owner</dt><dd>{{ $profile?->isVerified() ? 'Yes' : 'No' }}</dd></div>
                </dl>
            </x-card>

            <x-card title="History">
                <ul class="space-y-3 text-sm">
                    @forelse ($venue->activityLogs as $log)
                        <li>
                            <span class="font-semibold">{{ Str::of($log->action)->after('venue.')->ucfirst() }}</span>
                            by {{ $log->actor?->name ?? 'system' }}
                            <span class="block text-xs text-zinc-500">{{ $log->created_at->format('j M Y, g:i A') }}</span>
                            @if ($log->properties['reason'] ?? null)
                                <span class="block text-xs text-zinc-600">"{{ $log->properties['reason'] }}"</span>
                            @endif
                        </li>
                    @empty
                        <li class="text-zinc-600">No decisions yet.</li>
                    @endforelse
                </ul>
            </x-card>
        </aside>
    </div>
</x-layouts.admin>

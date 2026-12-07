{{-- Wireframe 7: venue and spaces editor. Sections 1-2 are one form; photos and spaces have their own forms. --}}
@php
    use App\Enums\VenueStatus;
    $canSubmit = in_array($venue->status, [VenueStatus::Draft, VenueStatus::Rejected], true);
@endphp

<x-layouts.owner :title="$venue->name">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('owner.venues.index') }}" class="text-sm underline underline-offset-4">&larr; Venues and spaces</a>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-bold sm:text-3xl">{{ $venue->name }}</h1>
                <x-badge :variant="$venue->status->badge()">{{ $venue->status->label() }}</x-badge>
            </div>
            <p class="mt-1 text-sm text-zinc-600">
                @switch($venue->status)
                    @case(VenueStatus::Approved) Changes to an approved venue go back to admin review before they show to customers. @break
                    @case(VenueStatus::Pending) An admin is reviewing this venue. It will be public once approved. @break
                    @case(VenueStatus::Suspended) This venue was suspended by an admin and is hidden from customers{{ $venue->rejection_reason ? ': '.$venue->rejection_reason : '.' }} @break
                    @default Add photos and at least one space, then submit the venue for approval.
                @endswitch
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-button form="venue-form" variant="secondary">{{ $canSubmit ? 'Save draft' : 'Save changes' }}</x-button>
            @if ($canSubmit)
                <x-button form="venue-form" name="action" value="submit">Submit for approval</x-button>
            @endif
        </div>
    </div>

    @if ($venue->status === VenueStatus::Rejected && $venue->rejection_reason)
        <div class="mb-4 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <strong>Rejected by an admin:</strong> {{ $venue->rejection_reason }} Fix this and submit again.
        </div>
    @endif

    <form id="venue-form" method="POST" action="{{ route('owner.venues.update', $venue) }}">
        @csrf @method('PUT')
        @include('owner.venues._details')
    </form>

    {{-- 3. Photos and video --}}
    <x-card title="3. Photos and video" class="mb-4">
        <x-slot:actions><span class="text-xs text-zinc-500">The cover photo is shown first everywhere</span></x-slot:actions>

        @if ($venue->media->isNotEmpty())
            <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($venue->media as $media)
                    <figure class="overflow-hidden rounded-md border {{ $media->is_cover ? 'border-zinc-900 ring-1 ring-zinc-900' : 'border-zinc-200' }}">
                        <div class="relative aspect-[4/3] bg-zinc-200">
                            @if ($media->isVideo())
                                <video src="{{ $media->url() }}" class="h-full w-full object-cover" muted preload="metadata"></video>
                                <x-badge variant="solid" class="absolute left-2 top-2">Video</x-badge>
                            @else
                                <img src="{{ $media->url() }}" alt="{{ $media->caption }}" class="h-full w-full object-cover" loading="lazy">
                            @endif
                            @if ($media->is_cover)
                                <x-badge variant="solid" class="absolute left-2 top-2">Cover</x-badge>
                            @endif
                        </div>
                        <figcaption class="flex flex-wrap items-center justify-between gap-1 p-2 text-xs">
                            <span class="truncate text-zinc-600">{{ $media->caption ?? $media->space?->name ?? '' }}</span>
                            <span class="flex gap-2">
                                @if (! $media->is_cover && ! $media->isVideo())
                                    <form method="POST" action="{{ route('owner.venues.media.cover', [$venue, $media]) }}">
                                        @csrf @method('PATCH')
                                        <button class="underline underline-offset-2">Make cover</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('owner.venues.media.destroy', [$venue, $media]) }}" data-confirm="Delete this file?">
                                    @csrf @method('DELETE')
                                    <button class="text-red-700 underline underline-offset-2">Delete</button>
                                </form>
                            </span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('owner.venues.media.store', $venue) }}" enctype="multipart/form-data"
              class="grid gap-4 rounded-md border border-dashed border-zinc-400 p-4 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end">
            @csrf
            <div>
                <label for="files" class="mb-1 block text-xs font-semibold text-zinc-700">Upload photos or video (up to 10 files)</label>
                <input id="files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.mp4,.webm"
                       class="block w-full text-sm file:mr-3 file:rounded-md file:border file:border-zinc-900 file:bg-white file:px-3 file:py-2 file:text-sm file:font-semibold">
                @error('files') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                @error('files.*') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <x-select name="space_id" label="Shows space (optional)" :options="$venue->spaces->pluck('name', 'id')" placeholder="Whole venue" />
            <x-input name="caption" label="Caption (optional)" placeholder="e.g. Stage view" />
            <x-button>Upload</x-button>
        </form>
    </x-card>

    {{-- 4. Spaces --}}
    <x-card title="4. Spaces" class="mb-4">
        <x-slot:actions>
            <x-button :href="route('owner.venues.spaces.create', $venue)" variant="secondary" size="sm">+ Add space</x-button>
        </x-slot:actions>

        @if ($venue->spaces->isEmpty())
            <p class="text-sm text-zinc-600">No spaces yet. A space is a hall, room or rooftop that customers book, with its own capacity and prices.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Space</th>
                            <th class="px-3 py-2 font-semibold">Guests</th>
                            <th class="px-3 py-2 font-semibold">Booked by</th>
                            <th class="px-3 py-2 font-semibold">Price</th>
                            <th class="px-3 py-2 font-semibold">Down payment</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($venue->spaces as $space)
                            <tr>
                                <td class="px-3 py-3 font-semibold">{{ $space->name }}</td>
                                <td class="px-3 py-3">{{ $space->capacityLabel() }}</td>
                                <td class="px-3 py-3">{{ $space->booking_mode->label() }}</td>
                                <td class="px-3 py-3">{{ $space->priceLabel() }}</td>
                                <td class="px-3 py-3">{{ $space->downPaymentLabel() }}</td>
                                <td class="px-3 py-3">{{ $space->is_active ? 'Active' : 'Inactive' }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex justify-end gap-2">
                                        <x-button :href="route('owner.venues.spaces.edit', [$venue, $space])" variant="secondary" size="sm">Edit</x-button>
                                        <form method="POST" action="{{ route('owner.venues.spaces.destroy', [$venue, $space]) }}" data-confirm="Remove {{ $space->name }}?">
                                            @csrf @method('DELETE')
                                            <x-button variant="secondary" size="sm">Remove</x-button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts.owner>

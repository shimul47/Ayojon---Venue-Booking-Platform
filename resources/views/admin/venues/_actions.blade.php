{{-- Approve / reject / suspend / reactivate buttons for one venue. Shown in the queue and on the preview page. --}}
@php
    use App\Enums\VenueStatus;
    $reasonField = 'reason_'.$venue->id;
@endphp

<div class="flex flex-col gap-2">
    <div class="flex flex-wrap gap-2">
        @unless ($hidePreview ?? false)
            <x-button :href="route('admin.venues.show', $venue)" variant="secondary" size="sm">Preview page</x-button>
        @endunless

        @if ($venue->status === VenueStatus::Pending)
            <form method="POST" action="{{ route('admin.venues.approve', $venue) }}">
                @csrf
                <x-button variant="success" size="sm">Approve</x-button>
            </form>
        @elseif ($venue->status === VenueStatus::Suspended)
            <form method="POST" action="{{ route('admin.venues.reactivate', $venue) }}" data-confirm="Make {{ $venue->name }} public again?">
                @csrf
                <x-button size="sm">Reactivate</x-button>
            </form>
        @endif
    </div>

    @if (in_array($venue->status, [VenueStatus::Pending, VenueStatus::Approved], true))
        @php($isReject = $venue->status === VenueStatus::Pending)
        <form method="POST" action="{{ route($isReject ? 'admin.venues.reject' : 'admin.venues.suspend', $venue) }}"
              class="flex flex-col gap-2" @unless ($isReject) data-confirm="Suspend {{ $venue->name }}? It will be hidden from customers." @endunless>
            @csrf
            <x-input :name="$reasonField" :placeholder="$isReject ? 'Reason, if rejecting (sent to owner)' : 'Reason for suspending (sent to owner)'"
                     :aria-label="$isReject ? 'Rejection reason' : 'Suspension reason'" />
            <div>
                <x-button variant="danger" size="sm">{{ $isReject ? 'Reject' : 'Suspend' }}</x-button>
            </div>
        </form>
    @endif

    @if (in_array($venue->status, [VenueStatus::Rejected, VenueStatus::Suspended], true) && $venue->rejection_reason)
        <p class="text-xs text-zinc-600"><span class="font-semibold">Reason:</span> {{ $venue->rejection_reason }}</p>
    @endif
</div>

<x-layouts.owner title="Bookings">
    <h1 class="text-2xl font-bold sm:text-3xl">Bookings</h1>
    <p class="mt-1 text-sm text-zinc-600">Answer new requests within {{ App\Support\Settings::ownerResponseHours() }} hours, or they expire and the date is released.</p>

    <nav class="mt-4 flex flex-wrap gap-2 text-sm">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('owner.bookings.index', ['tab' => $key]) }}"
               class="rounded-full border px-3 py-1.5 {{ $tab === $key ? 'border-zinc-900 bg-zinc-900 text-white' : 'border-zinc-300 bg-white hover:bg-zinc-100' }}">
                {{ $label }} ({{ $counts[$key] }})
            </a>
        @endforeach
    </nav>

    <x-card class="mt-4 p-0 sm:p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-zinc-50 text-xs text-zinc-600">
                    <tr>
                        <th class="px-4 py-2 font-semibold">Booking</th>
                        <th class="px-4 py-2 font-semibold">Customer</th>
                        <th class="px-4 py-2 font-semibold">When</th>
                        <th class="px-4 py-2 font-semibold">Total</th>
                        <th class="px-4 py-2 font-semibold">Status</th>
                        <th class="px-4 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @forelse ($bookings as $booking)
                        <tr class="align-top">
                            <td class="px-4 py-3">
                                <span class="font-semibold">{{ $booking->booking_code }}</span>
                                <span class="block text-xs text-zinc-600">{{ $booking->venue->name }} · {{ $booking->space->name }}</span>
                            </td>
                            <td class="px-4 py-3">{{ $booking->customer->name }}<span class="block text-xs text-zinc-600">{{ $booking->guest_count }} guests</span></td>
                            <td class="px-4 py-3">{{ $booking->whenLabel() }}</td>
                            <td class="px-4 py-3">{{ taka($booking->total_price) }}</td>
                            <td class="px-4 py-3">
                                <x-badge :variant="$booking->status->badge()">{{ $booking->status->ownerLabel() }}</x-badge>
                                @if ($booking->status === App\Enums\BookingStatus::Pending)
                                    <span class="mt-1 block text-xs text-zinc-600">Answer by {{ $booking->respond_by->format('j M, g:i A') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <x-button :href="route('owner.bookings.show', $booking)" size="sm" :variant="$booking->status === App\Enums\BookingStatus::Pending ? 'primary' : 'secondary'">
                                    {{ $booking->status === App\Enums\BookingStatus::Pending ? 'Answer' : 'View' }}
                                </x-button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-zinc-600">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    <div class="mt-6">{{ $bookings->links() }}</div>
</x-layouts.owner>

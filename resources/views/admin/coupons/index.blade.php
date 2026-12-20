{{-- Admin: all coupons with their conditions and how often they were used. --}}
<x-layouts.admin title="Coupons">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-2xl font-bold sm:text-3xl">Coupons</h1>
        <x-button :href="route('admin.coupons.create')">New coupon</x-button>
    </div>

    <x-card>
        @if ($coupons->isEmpty())
            <p class="text-sm text-zinc-600">No coupons yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Code</th>
                            <th class="px-3 py-2 font-semibold">Discount</th>
                            <th class="px-3 py-2 font-semibold">Conditions</th>
                            <th class="px-3 py-2 font-semibold">Used</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2"><span class="sr-only">Edit</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($coupons as $coupon)
                            @php
                                $conditions = array_filter([
                                    $coupon->min_booking_total !== null ? 'Booking of at least '.taka($coupon->min_booking_total) : null,
                                    $coupon->venue?->name,
                                    $coupon->category?->name,
                                    $coupon->starts_on ? 'From '.$coupon->starts_on->format('j M Y') : null,
                                    $coupon->ends_on ? 'Until '.$coupon->ends_on->format('j M Y') : null,
                                    $coupon->per_customer_limit ? $coupon->per_customer_limit.' per customer' : null,
                                ]);
                                $expired = $coupon->ends_on?->lt(today());
                            @endphp
                            <tr class="align-top">
                                <td class="px-3 py-3">
                                    <span class="font-semibold">{{ $coupon->code }}</span>
                                    @if ($coupon->description) <span class="block text-xs text-zinc-500">{{ $coupon->description }}</span> @endif
                                </td>
                                <td class="px-3 py-3">{{ $coupon->valueLabel() }}</td>
                                <td class="px-3 py-3 text-zinc-600">{{ implode(' · ', $conditions) ?: 'None' }}</td>
                                <td class="px-3 py-3">{{ $coupon->uses_count }}{{ $coupon->usage_limit ? ' of '.$coupon->usage_limit : '' }}</td>
                                <td class="px-3 py-3">
                                    <x-badge :variant="$coupon->is_active && ! $expired ? 'success' : 'muted'">{{ ! $coupon->is_active ? 'Off' : ($expired ? 'Expired' : 'Active') }}</x-badge>
                                </td>
                                <td class="px-3 py-3 text-right"><x-button :href="route('admin.coupons.edit', $coupon)" variant="secondary" size="sm">Edit</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $coupons->links() }}</div>
        @endif
    </x-card>
</x-layouts.admin>

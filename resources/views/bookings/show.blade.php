{{-- Customer: one booking, what happens next, cancel. --}}
@use('App\Enums\BookingStatus')

@use('App\Enums\PaymentStatus')
@php($payment = $booking->status === BookingStatus::Approved ? $booking->payments->last() : null)

<x-layouts.public :title="'Booking '.$booking->booking_code">
    <a href="{{ route('bookings.index') }}" class="text-sm underline underline-offset-4">&larr; My bookings</a>

    <div class="mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-bold">{{ $booking->booking_code }}</h1>
        <x-badge :variant="$booking->status->badge()">{{ $booking->status->label() }}</x-badge>
    </div>
    <p class="mt-1 text-sm text-zinc-600">{{ $booking->venue->name }} · {{ $booking->whenLabel() }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-4">
            @include('bookings._details')
        </div>

        <aside class="space-y-4">
            <x-card title="What happens next">
                <p class="text-sm text-zinc-700">
                    @switch($booking->status)
                        @case(BookingStatus::Pending)
                            The owner has until <strong>{{ $booking->respond_by->format('j M, g:i A') }}</strong> to answer.
                            The time is held for you until then. We will email you.
                            @break
                        @case(BookingStatus::Approved)
                            @if ($booking->payments->contains(fn ($p) => $p->status === PaymentStatus::Review && $p->needs_attention))
                                We received a payment, but we need to check it by hand. Your time stays reserved. Please don't pay again.
                                @break
                            @endif
                            Approved! Pay the down payment of <strong>{{ taka($booking->amount_paid_online) }}</strong>
                            by <strong>{{ $booking->pay_by->format('j M, g:i A') }}</strong> to confirm, or the request expires.
                            @break
                        @case(BookingStatus::Confirmed)
                            Your booking is confirmed. Pay the rest ({{ taka($booking->balance_due_at_venue) }}) at the venue.
                            @break
                        @case(BookingStatus::Completed)
                            We hope your event went well.
                            @break
                        @case(BookingStatus::Cancelled)
                            This booking is cancelled and the time was released.
                            @if ($booking->payments->contains(fn ($p) => $p->refunds->isNotEmpty())) See "Amounts" for your refund. @endif
                            @break
                        @default
                            This request is closed and the time was released. You can send a new request any time.
                    @endswitch
                </p>

                @can('pay', $booking)
                    @if ($payment?->status === PaymentStatus::Initiated)
                        <p role="status" class="mt-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">Your payment is not finished yet. You can continue where you left off.</p>
                    @elseif ($payment?->status === PaymentStatus::Failed)
                        <p role="alert" class="mt-3 rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $payment->failure_reason }}. You can try again.</p>
                    @endif
                    <form method="POST" action="{{ route('bookings.pay', $booking) }}" class="mt-4">
                        @csrf
                        <x-button class="w-full">{{ (float) $booking->amount_paid_online > 0 ? 'Pay '.taka($booking->amount_paid_online).' online' : 'Confirm booking' }}</x-button>
                    </form>
                @endcan
            </x-card>

            @can('pay', $booking)
                <x-card title="Coupon">
                    @if ($booking->coupon)
                        <p class="text-sm"><span class="font-semibold">{{ $booking->coupon->code }}</span>: you save {{ taka($booking->coupon_discount) }}.</p>
                        <form method="POST" action="{{ route('bookings.coupon.remove', $booking) }}" class="mt-3">
                            @csrf
                            @method('DELETE')
                            <x-button variant="link">Remove coupon</x-button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('bookings.coupon.apply', $booking) }}" class="space-y-3">
                            @csrf
                            <x-input name="coupon" label="Coupon code" maxlength="30" autocomplete="off" required />
                            <x-button variant="secondary" class="w-full">Apply</x-button>
                        </form>
                    @endif
                </x-card>
            @endcan

            @if ($booking->review)
                <x-card title="Your review">
                    <x-review :review="$booking->review" />
                    @if ($booking->review->status === App\Enums\ReviewStatus::Removed)
                        <p class="mt-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">An admin removed this review, so others can't see it. Reason: {{ $booking->review->removal_reason }}</p>
                    @endif
                </x-card>
            @elsecan('review', $booking)
                <x-card title="How was it?" id="review">
                    <form method="POST" action="{{ route('bookings.review', $booking) }}" class="space-y-3">
                        @csrf
                        <x-select name="rating" label="Your rating" placeholder="Choose" required
                                  :options="collect(App\Models\Review::RATINGS)->map(fn ($label, $stars) => str_repeat('★', $stars).' '.$label)" />
                        <x-textarea name="comment" label="Your review" rows="5" minlength="10" maxlength="2000" placeholder="The hall, the service, the food…" required />
                        <x-button class="w-full">Post review</x-button>
                    </form>
                    <p class="mt-2 text-xs text-zinc-500">Everyone can see it, with your name as "{{ App\Models\Review::publicName($booking->customer) }}". You can't change it later.</p>
                </x-card>
            @endif

            @can('cancel', $booking)
                <x-card title="Cancel request">
                    <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="space-y-3" data-confirm="Cancel this booking request?">
                        @csrf
                        <x-input name="reason" label="Reason (optional)" maxlength="255" />
                        <x-button variant="secondary" class="w-full">Cancel request</x-button>
                    </form>
                    <p class="mt-2 text-xs text-zinc-500">Nothing has been paid yet, so nothing is charged.</p>
                </x-card>
            @endcan

            @if ($offer)
                <x-card title="Cancel booking">
                    <p class="text-sm text-zinc-700">
                        @if ($offer['paisa'] > 0)
                            If you cancel now, <strong>{{ taka($offer['paisa'] / 100) }}</strong> ({{ $offer['percent'] }}% of what you paid online) goes back to your card.
                        @elseif ((float) $booking->amount_paid_online > 0)
                            If you cancel now, you get <strong>no refund</strong>.
                        @else
                            You paid nothing online, so there is nothing to refund.
                        @endif
                        @if ($booking->balance_status === 'paid') The rest you paid at the venue is not included; please ask the venue about it. @endif
                    </p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-zinc-500">
                        @foreach (App\Models\RefundPolicyRule::active()->get() as $rule) <li>{{ $rule->sentence() }}</li> @endforeach
                    </ul>
                    <form method="POST" action="{{ route('bookings.cancel-paid', $booking) }}" class="mt-3 space-y-3"
                          data-confirm="Cancel this booking? {{ $offer['paisa'] > 0 ? 'You get '.taka($offer['paisa'] / 100).' back.' : 'You get no money back.' }}">
                        @csrf
                        <input type="hidden" name="refund" value="{{ $offer['paisa'] }}">
                        <x-input name="reason" label="Reason (optional)" maxlength="255" />
                        <x-button variant="secondary" class="w-full">Cancel booking</x-button>
                    </form>
                </x-card>
            @endif

            <x-card title="Venue">
                <p class="text-sm font-semibold">{{ $booking->venue->name }}</p>
                <p class="text-sm text-zinc-600">{{ $booking->venue->address }}, {{ $booking->venue->city->name }}</p>
                @php($phone = $booking->venue->contact_phone ?? $booking->venue->owner->ownerProfile?->business_phone)
                @if ($phone) <p class="mt-2 text-sm"><a href="tel:{{ $phone }}" class="underline underline-offset-4">{{ $phone }}</a></p> @endif
                <p class="mt-2 flex flex-wrap gap-4 text-sm">
                    <a href="{{ route('venues.show', $booking->venue) }}" class="underline underline-offset-4">Venue page</a>
                    <a href="{{ route('messages.start', ['venue' => $booking->venue, 'booking' => $booking->id]) }}" class="underline underline-offset-4">Message the owner</a>
                </p>
            </x-card>
        </aside>
    </div>
</x-layouts.public>

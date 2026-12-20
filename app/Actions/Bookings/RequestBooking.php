<?php

namespace App\Actions\Bookings;

use App\Enums\BookingMode;
use App\Enums\BookingStatus;
use App\Enums\DownPaymentType;
use App\Exceptions\SlotTakenException;
use App\Models\Booking;
use App\Models\RefundPolicyRule;
use App\Models\Space;
use App\Models\SpaceSlot;
use App\Models\User;
use App\Notifications\BookingUpdate;
use App\Support\Occupancy;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * A customer requests a space. The booking starts PENDING and its time is locked at once
 * (space_occupancies), so nobody else can request it while the owner decides.
 */
class RequestBooking
{
    /**
     * Price of one booking, with every amount the booking stores.
     * Agreed rule (21 Dec 2026): the commission (5% of the total) is kept from the down payment, and the owner
     * receives the rest after the event. The down payment is never less than the commission, so an owner never owes us.
     * Bookings made before kept the old rule: owner_payout_amount = the whole down payment, commission paid after the event.
     */
    public function quote(Space $space, CarbonInterface $date, ?SpaceSlot $slot = null, ?string $start = null, ?string $end = null): array
    {
        $weekend = in_array($date->dayOfWeek, Settings::weekendDays(), true);
        $price = fn ($normal, $weekendPrice) => $weekend && $weekendPrice !== null ? (float) $weekendPrice : (float) $normal;

        [$startTime, $endTime, $unitPrice, $units] = match ($space->booking_mode) {
            BookingMode::FullDay => ['00:00:00', '24:00:00', $price($space->base_price, $space->weekend_price), 1],
            BookingMode::Slot => [$slot->start_time, $slot->end_time, $price($slot->price, $slot->weekend_price), 1],
            BookingMode::Hourly => [
                $start.':00', $end.':00', $price($space->base_price, $space->weekend_price),
                (Occupancy::minutes($end) - Occupancy::minutes($start)) / 60,
            ],
        };

        $total = round($unitPrice * $units, 2);
        $downPayment = $space->down_payment_type === DownPaymentType::Percent
            ? round($total * (float) $space->down_payment_value / 100, 2)
            : min((float) $space->down_payment_value, $total);
        $rate = $space->venue->commissionRate();
        $commission = round($total * $rate / 100, 2);
        $downPayment = min(max($downPayment, $commission), $total); // the customer pays the same in total, only more of it online

        return [
            'slot_id' => $slot?->id,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_full_day' => $space->booking_mode === BookingMode::FullDay,
            'is_weekend' => $weekend,
            'unit_price' => $unitPrice,
            'billable_units' => $units,
            'total_price' => $total,
            'commission_rate' => $rate,
            'commission_amount' => $commission,
            'down_payment_amount' => $downPayment,
            'coupon_discount' => 0,
            'amount_paid_online' => $downPayment,
            'owner_payout_amount' => round($downPayment - $commission, 2),
            'balance_due_at_venue' => round($total - $downPayment, 2),
        ];
    }

    /**
     * @param  array{date: CarbonInterface, slot: ?SpaceSlot, start: ?string, end: ?string, guest_count: int, event_type: ?string, customer_note: ?string}  $data
     *
     * @throws SlotTakenException when the time was taken a moment ago
     */
    public function handle(User $customer, Space $space, array $data): Booking
    {
        $quote = $this->quote($space, $data['date'], $data['slot'], $data['start'], $data['end']);

        $booking = DB::transaction(function () use ($customer, $space, $data, $quote) {
            $startsAt = $data['date']->copy()->setTimeFromTimeString($quote['start_time']);

            $booking = new Booking([
                ...$quote,
                'user_id' => $customer->id,
                'venue_id' => $space->venue_id,
                'space_id' => $space->id,
                'booking_date' => $data['date']->toDateString(),
                'guest_count' => $data['guest_count'],
                'event_type' => $data['event_type'],
                'customer_note' => $data['customer_note'],
                // The owner must answer within the setting's hours, and before the event starts.
                'respond_by' => now()->addHours(Settings::ownerResponseHours())->min($startsAt),
                'refund_rules' => RefundPolicyRule::snapshot(),
            ]);
            $booking->status = BookingStatus::Pending;
            $booking->booking_code = 'NEW-'.bin2hex(random_bytes(6)); // replaced below once the id is known
            $booking->save();

            $booking->booking_code = Booking::codeFor($booking->id);
            $booking->save();

            $units = $quote['is_full_day'] ? Occupancy::wholeDay() : Occupancy::units($quote['start_time'], $quote['end_time']);
            Occupancy::lock($space, $data['date'], $units, bookingId: $booking->id);

            $booking->histories()->create(['to_status' => BookingStatus::Pending->value, 'changed_by' => $customer->id]);

            return $booking;
        });

        $space->venue->owner->notify(new BookingUpdate($booking, 'requested'));

        return $booking;
    }
}

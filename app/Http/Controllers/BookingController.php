<?php

namespace App\Http\Controllers;

use App\Actions\Bookings\RequestBooking;
use App\Actions\Payments\PayDownPayment;
use App\Actions\Payments\RefundPayment;
use App\Enums\BookingMode;
use App\Enums\BookingStatus;
use App\Exceptions\SlotTakenException;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\CustomerPreset;
use App\Models\Venue;
use App\Services\Stripe\StripeException;
use App\Support\Occupancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function create(Request $request, Venue $venue, RequestBooking $action): View
    {
        abort_unless($venue->isPubliclyVisible(), 404);

        $venue->load(['spaces' => fn ($q) => $q->where('is_active', true), 'spaces.slots' => fn ($q) => $q->where('is_active', true)]);
        $space = $venue->spaces->firstWhere('id', $request->integer('space')) ?? $venue->spaces->first();
        abort_unless($space, 404);

        $date = $this->dateFrom($request->query('date'));
        $taken = $date ? Occupancy::takenOn($space, $date) : [];
        return view('bookings.create', [
            'venue' => $venue,
            'space' => $space,
            'date' => $date,
            'status' => $date ? $space->dayStatus($taken) : null,
            'note' => $date ? $space->availabilityNote($taken) : null,
            'freeSlots' => $date && $space->booking_mode === BookingMode::Slot ? $space->freeSlots($taken) : collect(),
            'freeWindows' => $date && $space->booking_mode === BookingMode::Hourly ? $space->freeWindows($taken) : [],
            'quote' => $date && $space->booking_mode === BookingMode::FullDay ? $action->quote($space, $date) : null,
            'slotQuotes' => $date && $space->booking_mode === BookingMode::Slot
                ? $space->slots->mapWithKeys(fn ($slot) => [$slot->id => $action->quote($space, $date, $slot)])
                : collect(),
            'hourlyRate' => $date && $space->booking_mode === BookingMode::Hourly ? $action->quote($space, $date, null, '00:00', '01:00')['unit_price'] : null,
            'timeOptions' => $space->booking_mode === BookingMode::Hourly ? $this->timeOptions($space->open_time, $space->close_time) : [],
            'eventTypes' => CustomerPreset::EVENT_TYPES,
        ]);
    }

    public function store(BookingRequest $request, Venue $venue, RequestBooking $action): RedirectResponse
    {
        abort_unless($venue->isPubliclyVisible(), 404);
        try {
            $booking = $action->handle($request->user(), $request->space(), $request->bookingData());
        } catch (SlotTakenException) {
            return back()->withInput()->withErrors([
                'date' => 'Sorry, this time was just taken or is not available. Please choose another time.',
            ]);
        }
        return redirect()->route('bookings.show', $booking)
            ->with('status', 'Request sent. The owner has until '.$booking->respond_by->format('j M, g:i A').' to answer; we will email you.');
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['upcoming', 'past', 'closed'], true) ? $request->query('tab') : 'upcoming';
        $statuses = match ($tab) {
            'upcoming' => BookingStatus::open(),
            'past' => [BookingStatus::Completed],
            'closed' => BookingStatus::closed(),
        };
        $bookings = $request->user()->bookings()
            ->whereIn('status', $statuses)
            ->with(['venue.city', 'venue.cover', 'space', 'slot'])
            ->withExists('review')
            ->orderBy('booking_date', $tab === 'upcoming' ? 'asc' : 'desc')
            ->paginate(10)
            ->withQueryString();
        return view('bookings.index', compact('bookings', 'tab'));
    }

    public function show(Booking $booking): View
    {
        Gate::authorize('view', $booking);
        $booking->load(['venue.city', 'venue.owner.ownerProfile', 'space', 'slot', 'histories.changedBy', 'payments.refunds', 'review.customer']);

        return view('bookings.show', ['booking' => $booking, 'offer' => Gate::allows('cancelPaid', $booking) ? $booking->refundOffer() : null]);
    }

    public function cancel(Request $request, Booking $booking, PayDownPayment $payments): RedirectResponse
    {
        Gate::authorize('cancel', $booking);
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;
        try {
            $payments->closeOpen($booking, 'The booking was cancelled'); // confirms the booking instead if it was just paid
        } catch (StripeException $e) {
            report($e);

            return redirect()->route('bookings.show', $booking)
                ->with('error', 'We could not check if your payment went through, so nothing was cancelled. Please try again in a few minutes.');
        }
        $booking->cancel($request->user(), $reason)
            ? session()->flash('status', 'Request cancelled. Nothing was charged.')
            : session()->flash('error', 'This booking can no longer be cancelled here.');
        return redirect()->route('bookings.show', $booking);
    }

    /** Cancel after paying: the refund policy decides how much goes back. */
    public function cancelPaid(Request $request, Booking $booking, RefundPayment $action): RedirectResponse
    {
        Gate::authorize('view', $booking);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255'], 'refund' => ['required', 'integer', 'min:0']]);
        $page = redirect()->route('bookings.show', $booking);
        if (Gate::denies('cancelPaid', $booking)) {
            return $page->with('error', 'This booking can no longer be cancelled here.');
        }

        $refunded = $action->cancelBooking($booking, $request->user(), $data['reason'] ?? null, (int) $data['refund']);

        return match (true) {
            $refunded === null => $page->with('error', 'The refund amount has changed, so nothing was cancelled. Please check the new amount and try again.'),
            $refunded === 0 => $page->with('status', 'Your booking is cancelled.'),
            default => $page->with('status', 'Your booking is cancelled. '.taka($refunded / 100).' goes back to your card; we email you when it is sent.'),
        };
    }

    private function dateFrom(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = Carbon::createFromFormat('!Y-m-d', $value);
        return $date && $date->gt(today()) && $date->lte(today()->addYear()) ? $date : null;
    }

    private function timeOptions(string $open, string $close): array
    {
        $options = [];
        for ($m = Occupancy::minutes($open); $m <= Occupancy::minutes($close); $m += Occupancy::unitMinutes()) {
            $time = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $options[$time] = time_label($time);
        }
        return $options;
    }
}

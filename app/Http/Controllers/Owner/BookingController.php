<?php

namespace App\Http\Controllers\Owner;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class BookingController extends Controller
{
    private const TABS = [
        'requests' => 'New requests',
        'upcoming' => 'Upcoming',
        'past' => 'Past',
        'closed' => 'Rejected, expired, cancelled',
    ];

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'requests';
        $statusesFor = fn (string $tab) => match ($tab) {
            'requests' => [BookingStatus::Pending],
            'upcoming' => [BookingStatus::Approved, BookingStatus::Confirmed],
            'past' => [BookingStatus::Completed],
            'closed' => BookingStatus::closed(),
        };

        $base = Booking::forOwner($request->user());
        $counts = collect(self::TABS)->map(fn ($label, $key) => (clone $base)->whereIn('status', $statusesFor($key))->count());
        $bookings = (clone $base)
            ->whereIn('status', $statusesFor($tab))
            ->with(['customer', 'venue', 'space', 'slot'])
            ->when($tab === 'requests', fn ($q) => $q->orderBy('respond_by'))
            ->when($tab === 'upcoming', fn ($q) => $q->orderBy('booking_date')->orderBy('start_time'))
            ->when(in_array($tab, ['past', 'closed'], true), fn ($q) => $q->orderByDesc('booking_date'))
            ->paginate(15)
            ->withQueryString();

        return view('owner.bookings.index', ['bookings' => $bookings, 'tab' => $tab, 'tabs' => self::TABS, 'counts' => $counts]);
    }

    public function show(Booking $booking): View
    {
        Gate::authorize('view', $booking);
        $booking->load(['customer', 'venue', 'space', 'slot', 'histories.changedBy']);
        return view('owner.bookings.show', compact('booking'));
    }

    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('respond', $booking);
        return $booking->approve($request->user())
            ? back()->with('status', 'Approved. The customer has until '.$booking->pay_by->format('j M, g:i A').' to pay the down payment.')
            : back()->with('error', 'This request has already expired or been answered.');
    }

    public function reject(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('respond', $booking);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        return $booking->reject($request->user(), $reason)
            ? back()->with('status', 'Rejected. The customer was told, and the time is free again.')
            : back()->with('error', 'This request has already expired or been answered.');
    }

    public function balancePaid(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('markBalancePaid', $booking);
        $booking->markBalancePaid($request->user());
        return back()->with('status', 'Marked as paid at the venue.');
    }
}

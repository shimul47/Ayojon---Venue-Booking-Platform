<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Every booking, to look things up. Cancelling a paid booking is done from its payment. */
class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $search = is_string($request->query('q')) ? trim($request->query('q')) : '';
        [$from, $to] = [$this->day($request, 'from'), $this->day($request, 'to')];
        $bookings = fn () => Booking::query()
            ->when($from, fn (Builder $q) => $q->whereDate('booking_date', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('booking_date', '<=', $to))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn (Builder $q) => $q->whereLike('booking_code', $like)
                    ->orWhereHas('customer', fn (Builder $c) => $c->withTrashed()->where(fn (Builder $w) => $w->whereLike('name', $like)->orWhereLike('email', $like)))
                    ->orWhereHas('venue', fn (Builder $v) => $v->withTrashed()->whereLike('name', $like)));
            });
        $tabs = [
            'all' => $bookings,
            'requests' => fn () => $bookings()->whereIn('status', [BookingStatus::Pending, BookingStatus::Approved]),
            'confirmed' => fn () => $bookings()->where('status', BookingStatus::Confirmed),
            'completed' => fn () => $bookings()->where('status', BookingStatus::Completed),
            'closed' => fn () => $bookings()->whereIn('status', BookingStatus::closed()),
        ];
        $tab = is_string($request->query('tab')) && isset($tabs[$request->query('tab')]) ? $request->query('tab') : 'all';

        return view('admin.bookings.index', [
            'tab' => $tab,
            'filters' => array_filter(['q' => $search, 'from' => $from, 'to' => $to]),
            'counts' => array_map(fn ($query) => $query()->count(), $tabs),
            'bookings' => $tabs[$tab]()->with(['customer', 'venue', 'space', 'slot'])->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Booking $booking): View
    {
        $booking->load(['customer', 'venue.owner.ownerProfile', 'space', 'slot', 'histories.changedBy', 'payments.refunds', 'payout', 'commission']);

        return view('admin.bookings.show', compact('booking'));
    }

    /** A valid date from the address bar, or null. */
    private function day(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1]) ? $value : null;
    }
}

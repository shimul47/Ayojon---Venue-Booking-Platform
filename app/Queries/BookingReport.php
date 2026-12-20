<?php

namespace App\Queries;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Models\Venue;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Bookings by event date, for the dashboards, the report pages and the exports: all figures come from here.
 * Counts confirmed and completed bookings, and cancelled ones of which the owner keeps a part of the down payment.
 */
class BookingReport
{
    public const MAX_MONTHS = 24;

    /** The commission kept from the down payment: all of it since 21 Dec 2026, nothing for older bookings. */
    private const WITHHELD = '(bookings.down_payment_amount - bookings.owner_payout_amount)';

    /** An admin raised the payout above the down payment less commission: that much commission was given back. */
    private const GIVEN_BACK = "case when payouts.status != 'cancelled' and payouts.amount > bookings.owner_payout_amount then payouts.amount - bookings.owner_payout_amount else 0 end";

    /**
     * What the owner keeps: the payout (the down payment less the kept commission, less after a refund) + the rest paid
     * at the venue − the commission still to pay after the event (older bookings). A cancelled booking: only the payout.
     */
    private const EARNED = "case when bookings.status = 'cancelled' then payouts.amount
        else coalesce(case when payouts.status = 'cancelled' then 0 else payouts.amount end, bookings.owner_payout_amount) + bookings.balance_due_at_venue
            - case when commissions.status = 'waived' then 0 else bookings.commission_amount - ".self::WITHHELD.' end end';

    /** No commission on cancelled bookings. */
    private const COMMISSION = "case when bookings.status = 'cancelled' then 0
        else case when commissions.status = 'waived' then ".self::WITHHELD.' else bookings.commission_amount end - '.self::GIVEN_BACK.' end';

    /** Nothing was held when a booking was cancelled, so its price doesn't count. */
    private const VALUE = "case when bookings.status = 'cancelled' then 0 else bookings.total_price end";

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?User $owner = null, // null: the whole platform
        public readonly ?int $venueId = null,
    ) {}

    /** ?from= ?to= ?venue= from the address bar. Without valid dates: this year. */
    public static function fromRequest(Request $request, ?User $owner = null): self
    {
        $from = self::date($request->query('from')) ?? CarbonImmutable::today()->startOfYear();
        $to = self::date($request->query('to')) ?? $from->endOfYear()->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $venue = $request->query('venue');

        return new self($from, $to->min($from->addMonthsNoOverflow(self::MAX_MONTHS)->subDay()), $owner, is_string($venue) && ctype_digit($venue) ? (int) $venue : null);
    }

    /** The 12 months shown on the dashboards: half a year back, and what is already booked ahead. */
    public static function aroundToday(?User $owner = null): self
    {
        $month = CarbonImmutable::today()->startOfMonth();

        return new self($month->subMonths(6), $month->addMonths(6)->subDay(), $owner);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $value, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
            ? CarbonImmutable::parse($value) : null;
    }

    /** "1 Jan 2026 – 31 Dec 2026" */
    public function period(): string
    {
        return $this->from->format('j M Y').' – '.$this->to->format('j M Y');
    }

    /** For links that keep the same filters. */
    public function query(): array
    {
        return array_filter(['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'venue' => $this->venueId]);
    }

    /**
     * value, commission and earned are about events that are over (earned also has the kept down payments);
     * upcoming_value and expected about confirmed ones still to come.
     *
     * @return array{completed: int, upcoming: int, cancelled: int, value: float, commission: float, earned: float, upcoming_value: float, expected: float}
     */
    public function totals(): array
    {
        $rows = $this->base()->toBase()->groupBy('bookings.status')
            ->selectRaw('bookings.status, count(*) as bookings, sum('.self::VALUE.') as total_value, sum('.self::COMMISSION.') as commission, sum('.self::EARNED.') as earned')
            ->get()->keyBy('status');
        $of = fn (string $status, string $key) => round((float) ($rows[$status]->{$key} ?? 0), 2);

        return [
            'completed' => (int) $of('completed', 'bookings'),
            'upcoming' => (int) $of('confirmed', 'bookings'),
            'cancelled' => (int) $of('cancelled', 'bookings'),
            'value' => $of('completed', 'total_value'),
            'commission' => $of('completed', 'commission'),
            'earned' => round($of('completed', 'earned') + $of('cancelled', 'earned'), 2),
            'upcoming_value' => $of('confirmed', 'total_value'),
            'expected' => $of('confirmed', 'earned'),
        ];
    }

    /**
     * One entry per month of the period, also the empty ones. Cancelled bookings don't count here.
     *
     * @return Collection<string, array{month: CarbonImmutable, count: int, value: float, earned: float}>
     */
    public function months(): Collection
    {
        $months = collect();
        for ($month = $this->from->startOfMonth(); $month->lte($this->to); $month = $month->addMonth()) {
            $months[$month->format('Y-m')] = ['month' => $month, 'count' => 0, 'value' => 0.0, 'earned' => 0.0];
        }
        // Grouped by day, because SQLite and MariaDB have different functions for months.
        $days = $this->base()->where('bookings.status', '!=', BookingStatus::Cancelled)->toBase()->groupBy('bookings.booking_date')
            ->selectRaw('bookings.booking_date, count(*) as bookings, sum('.self::VALUE.') as total_value, sum('.self::EARNED.') as earned')->get();
        foreach ($days as $day) {
            $key = substr($day->booking_date, 0, 7);
            $old = $months[$key];
            $months[$key] = ['month' => $old['month'], 'count' => $old['count'] + (int) $day->bookings, 'value' => round($old['value'] + $day->total_value, 2), 'earned' => round($old['earned'] + $day->earned, 2)];
        }

        return $months;
    }

    /** @return Collection<int, object{name: string, bookings: int, total_value: float, commission: float, earned: float}> the venues with the highest value first */
    public function venues(int $limit = 10): Collection
    {
        // Sorted here: with "order by ... limit" MariaDB reads the bookings in random order through an index,
        // which took 4 seconds instead of 0.1 for 20,000 bookings on a server with little memory.
        $rows = $this->base()->toBase()->groupBy('bookings.venue_id')
            ->selectRaw("bookings.venue_id, sum(case when bookings.status = 'cancelled' then 0 else 1 end) as bookings, sum(".self::VALUE.') as total_value, sum('.self::COMMISSION.') as commission, sum('.self::EARNED.') as earned')
            ->get()->sortBy([['total_value', 'desc'], ['venue_id', 'asc']])->take($limit)->values();
        $names = Venue::withTrashed()->whereKey($rows->pluck('venue_id'))->pluck('name', 'id');

        return $rows->each(fn (object $row) => $row->name = $names[$row->venue_id]);
    }

    /** The bookings themselves, each with "commission_due" and "earned". */
    public function bookings(): Builder
    {
        return $this->base()->select('bookings.*')->selectRaw(self::COMMISSION.' as commission_due, '.self::EARNED.' as earned')
            ->with(['venue', 'space', 'slot', 'customer'])->orderBy('bookings.booking_date')->orderBy('bookings.id');
    }

    /**
     * All bookings without holding them in memory: one month at a time.
     *
     * @return Generator<Booking>
     */
    public function each(): Generator
    {
        for ($from = $this->from; $from->lte($this->to); $from = $from->startOfMonth()->addMonth()) {
            yield from (new self($from, $from->endOfMonth()->startOfDay()->min($this->to), $this->owner, $this->venueId))->bookings()->get();
        }
    }

    private function base(): Builder
    {
        return Booking::query()
            ->leftJoin('payouts', 'payouts.booking_id', '=', 'bookings.id')
            ->leftJoin('commissions', 'commissions.booking_id', '=', 'bookings.id')
            ->when($this->owner, fn (Builder $q) => $q->forOwner($this->owner))
            ->when($this->venueId, fn (Builder $q) => $q->where('bookings.venue_id', $this->venueId))
            ->where('bookings.booking_date', '>=', $this->from->toDateString())
            ->where('bookings.booking_date', '<', $this->to->addDay()->toDateString())
            ->where(fn (Builder $q) => $q->whereIn('bookings.status', [BookingStatus::Confirmed, BookingStatus::Completed])
                ->orWhere(fn (Builder $c) => $c->where('bookings.status', BookingStatus::Cancelled)->where('payouts.status', '!=', 'cancelled')->where('payouts.amount', '>', 0)));
    }
}

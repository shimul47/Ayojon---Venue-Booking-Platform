<?php

namespace App\Queries;

use App\Enums\BookingMode;
use App\Models\Venue;
use App\Support\Occupancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Public venue search (home page).
 *
 * Filters come from the query string: city, area, categories[] (or category), guests,
 * min_budget, max_budget, modes[] (or mode), amenities[], rating. Bad values are ignored, not errors.
 *
 * Price of one booking option:
 *   full day → day price, hourly → min_hours × hourly price, slot → the slot price.
 * Weekday and weekend prices can differ, so an option matches a budget when its
 * [cheaper, dearer] price range overlaps [min_budget, max_budget].
 */
class VenueSearch
{
    public const FILTER_KEYS = ['city', 'area', 'date', 'categories', 'category', 'guests', 'min_budget', 'max_budget', 'modes', 'mode', 'amenities', 'rating'];

    public const SORTS = [
        'recommended' => 'Recommended',
        'rating' => 'Top rated',
        'price_low' => 'Price: low to high',
        'price_high' => 'Price: high to low',
        'newest' => 'Newest',
    ];

    public const RATINGS = ['4.5' => '4.5 and up', '4' => '4 and up', '3' => '3 and up'];

    private const HOURS = "(CASE WHEN spaces.booking_mode = 'hourly' THEN COALESCE(spaces.min_hours, 1) ELSE 1 END)";

    private const SPACE_LOW = '(CASE WHEN spaces.weekend_price < spaces.base_price THEN spaces.weekend_price ELSE spaces.base_price END) * '.self::HOURS;

    private const SPACE_HIGH = '(CASE WHEN spaces.weekend_price > spaces.base_price THEN spaces.weekend_price ELSE spaces.base_price END) * '.self::HOURS;

    private const SLOT_LOW = '(CASE WHEN space_slots.weekend_price < space_slots.price THEN space_slots.weekend_price ELSE space_slots.price END)';

    private const SLOT_HIGH = '(CASE WHEN space_slots.weekend_price > space_slots.price THEN space_slots.weekend_price ELSE space_slots.price END)';

    /** Turn raw query-string input into clean filters; anything invalid is dropped. */
    public static function clean(array $input): array
    {
        $text = fn ($value) => is_scalar($value) ? trim((string) $value) : '';
        $positiveInt = function ($value) {
            $int = filter_var($value, FILTER_VALIDATE_INT);

            return $int !== false && $int > 0 ? $int : null;
        };
        $money = function ($value) {
            $number = filter_var($value, FILTER_VALIDATE_FLOAT);

            return $number !== false && $number >= 0 ? (int) round($number) : null;
        };
        $list = fn (string $many, string $one) => array_merge((array) ($input[$many] ?? []), (array) ($input[$one] ?? []));
        $ids = fn (array $values) => array_values(array_unique(array_filter(array_map($positiveInt, $values))));

        $filters = [
            'city' => $positiveInt($input['city'] ?? null),
            'area' => mb_substr($text($input['area'] ?? null), 0, 100) ?: null,
            'date' => self::cleanDate($text($input['date'] ?? null)),
            'categories' => $ids($list('categories', 'category')),
            'guests' => $positiveInt($input['guests'] ?? null),
            'min_budget' => $money($input['min_budget'] ?? null),
            'max_budget' => $money($input['max_budget'] ?? null),
            'modes' => array_values(array_unique(array_filter(
                array_map($text, $list('modes', 'mode')),
                fn ($mode) => BookingMode::tryFrom($mode) !== null,
            ))),
            'amenities' => $ids((array) ($input['amenities'] ?? [])),
            'rating' => array_key_exists($text($input['rating'] ?? null), self::RATINGS) ? (float) $input['rating'] : null,
        ];

        if ($filters['min_budget'] === 0) {
            $filters['min_budget'] = null;
        }
        if ($filters['min_budget'] !== null && $filters['max_budget'] !== null && $filters['min_budget'] > $filters['max_budget']) {
            [$filters['min_budget'], $filters['max_budget']] = [$filters['max_budget'], $filters['min_budget']];
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== []);
    }

    /** "2026-12-25" from today up to a year ahead; anything else => null. */
    private static function cleanDate(string $value): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return null;
        }

        return $value >= today()->toDateString() && $value <= today()->addYear()->toDateString() ? $value : null;
    }

    public static function cleanSort(mixed $sort): string
    {
        return is_string($sort) && array_key_exists($sort, self::SORTS) ? $sort : 'recommended';
    }

    /** True when the request carries any search filter (sort and page don't count). */
    public static function hasFilters(array $input): bool
    {
        return self::clean($input) !== [];
    }

    /** Public venues matching the filters, each with a "from_price" column. */
    public static function query(array $filters, string $sort = 'recommended'): Builder
    {
        $query = Venue::query()
            ->publiclyVisible()
            ->select('venues.*')
            ->selectSub(self::fromPriceQuery(), 'from_price');

        if (isset($filters['city'])) {
            $query->where('venues.city_id', $filters['city']);
        }

        if (isset($filters['area'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['area']).'%';
            $query->where(fn (Builder $q) => $q->where('venues.area', 'like', $like)
                ->orWhere('venues.address', 'like', $like)
                ->orWhere('venues.name', 'like', $like));
        }

        if (isset($filters['categories'])) {
            $query->whereIn('venues.category_id', $filters['categories']);
        }

        // The venue must have all chosen amenities.
        foreach ($filters['amenities'] ?? [] as $amenityId) {
            $query->whereHas('amenities', fn (Builder $q) => $q->where('amenities.id', $amenityId));
        }

        if (isset($filters['rating'])) {
            $query->where('venues.avg_rating', '>=', $filters['rating']);
        }

        // Spaces with nothing left to book on the event date (bookings and owner blocks).
        $fullSpaceIds = isset($filters['date']) ? Occupancy::fullSpaceIds($filters['date']) : [];

        // Date, guests, booking mode and budget must all be met by the SAME space.
        $query->whereHas('spaces', function (Builder $space) use ($filters, $fullSpaceIds) {
            $space->where('spaces.is_active', true);

            if ($fullSpaceIds !== []) {
                $space->whereNotIn('spaces.id', $fullSpaceIds);
            }

            if (isset($filters['guests'])) {
                $space->where('spaces.capacity_max', '>=', $filters['guests']);
            }
            if (isset($filters['modes'])) {
                $space->whereIn('spaces.booking_mode', $filters['modes']);
            }
            if (isset($filters['min_budget']) || isset($filters['max_budget'])) {
                $min = $filters['min_budget'] ?? 0;
                $max = $filters['max_budget'] ?? PHP_INT_MAX;

                $space->where(fn (Builder $q) => $q
                    ->where(fn (Builder $q) => $q->where('spaces.booking_mode', '!=', BookingMode::Slot->value)
                        ->whereRaw(self::SPACE_LOW.' <= ?', [$max])
                        ->whereRaw(self::SPACE_HIGH.' >= ?', [$min]))
                    ->orWhere(fn (Builder $q) => $q->where('spaces.booking_mode', BookingMode::Slot->value)
                        ->whereHas('slots', fn (Builder $slot) => $slot->where('space_slots.is_active', true)
                            ->whereRaw(self::SLOT_LOW.' <= ?', [$max])
                            ->whereRaw(self::SLOT_HIGH.' >= ?', [$min]))));
            }
        });

        match ($sort) {
            'rating' => $query->orderByDesc('venues.avg_rating')->orderByDesc('venues.review_count'),
            'price_low' => $query->orderByRaw('from_price IS NULL')->orderBy('from_price'),
            'price_high' => $query->orderByRaw('from_price IS NULL')->orderByDesc('from_price'),
            'newest' => $query->orderByDesc('venues.created_at'),
            default => $query->orderByDesc('venues.is_featured')->orderByDesc('venues.avg_rating')->orderByDesc('venues.booking_count'),
        };

        return $query->orderByDesc('venues.id');
    }

    /** Cheapest booking at the venue: the lowest price among its active spaces and active slots. */
    private static function fromPriceQuery(): QueryBuilder
    {
        return DB::table('spaces')
            ->leftJoin('space_slots', fn ($join) => $join->on('space_slots.space_id', '=', 'spaces.id')->where('space_slots.is_active', true))
            ->selectRaw("MIN(CASE WHEN spaces.booking_mode = 'slot' THEN ".self::SLOT_LOW.' ELSE '.self::SPACE_LOW.' END)')
            ->whereColumn('spaces.venue_id', 'venues.id')
            ->where('spaces.is_active', true)
            ->whereNull('spaces.deleted_at');
    }

    /**
     * Short labels for the chosen filters, e.g. ["Dhaka", "Gulshan", "300 guests", "Up to ৳60,000"].
     *
     * @param  Collection  $cities  id => name
     * @param  Collection  $categories  id => name
     * @param  Collection  $amenities  id => name
     */
    public static function describe(array $filters, Collection $cities, Collection $categories, Collection $amenities): array
    {
        $chips = [];

        if (isset($filters['city'])) {
            $chips[] = $cities->get($filters['city']);
        }
        $chips[] = $filters['area'] ?? null;
        if (isset($filters['date'])) {
            $chips[] = Carbon::parse($filters['date'])->format('D, j M Y');
        }
        foreach ($filters['categories'] ?? [] as $id) {
            $chips[] = $categories->get($id);
        }
        if (isset($filters['guests'])) {
            $chips[] = number_format($filters['guests']).' guests';
        }

        $min = $filters['min_budget'] ?? null;
        $max = $filters['max_budget'] ?? null;
        $chips[] = match (true) {
            $min !== null && $max !== null => taka($min).' – '.taka($max),
            $max !== null => 'Up to '.taka($max),
            $min !== null => 'From '.taka($min),
            default => null,
        };

        foreach ($filters['modes'] ?? [] as $mode) {
            $chips[] = BookingMode::from($mode)->label();
        }
        foreach ($filters['amenities'] ?? [] as $id) {
            $chips[] = $amenities->get($id);
        }
        if (isset($filters['rating'])) {
            $chips[] = '★ '.$filters['rating'].'+';
        }

        return array_values(array_filter($chips));
    }
}

<?php

namespace App\Support;

use App\Exceptions\SlotTakenException;
use App\Models\Space;
use App\Models\SpaceOccupancy;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The double-booking lock (space_occupancies).
 *
 * A day is split into units of occupancy_unit_minutes (30 → 48 units: 0 = 00:00–00:30 … 47 = 23:30–24:00).
 * Bookings and owner blocks insert one row per unit, inside the same transaction as the booking/block.
 * The UNIQUE key (space_id, occupied_date, unit) makes the database reject any overlap,
 * even when two people click at the same moment.
 */
class Occupancy
{
    public static function unitMinutes(): int
    {
        return Settings::occupancyUnitMinutes();
    }

    public static function unitsPerDay(): int
    {
        return intdiv(24 * 60, self::unitMinutes());
    }

    /** "17:30:00" => 1050. Midnight at the end of a day ("24:00") => 1440. */
    public static function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }

    /** "17:00" – "23:00" => [34 … 45]. The end time is not included; uneven times round outwards. */
    public static function units(string $start, string $end): array
    {
        $size = self::unitMinutes();
        $first = intdiv(self::minutes($start), $size);
        $last = intdiv(self::minutes($end) - 1, $size);

        return $last >= $first ? range($first, min($last, self::unitsPerDay() - 1)) : [];
    }

    /** [0 … 47] */
    public static function wholeDay(): array
    {
        return range(0, self::unitsPerDay() - 1);
    }

    /** Unit number => "HH:MM" of its start, e.g. 34 => "17:00". */
    public static function unitStart(int $unit): string
    {
        $minutes = $unit * self::unitMinutes();

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * Take the units. Call inside the same DB transaction that creates the booking or block.
     *
     * @throws SlotTakenException when any unit is already taken
     */
    public static function lock(Space $space, CarbonInterface|string $date, array $units, ?int $bookingId = null, ?int $blockId = null): void
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;
        $now = now();

        $rows = array_map(fn (int $unit) => [
            'space_id' => $space->id,
            'occupied_date' => $date,
            'unit' => $unit,
            'booking_id' => $bookingId,
            'block_id' => $blockId,
            'created_at' => $now,
        ], array_values(array_unique($units)));

        try {
            SpaceOccupancy::insert($rows);
        } catch (UniqueConstraintViolationException) {
            throw new SlotTakenException;
        }
    }

    /** Taken units per date for one space: ['2026-12-25' => [0, 1, …], …]. */
    public static function takenBetween(Space $space, CarbonInterface $from, CarbonInterface $to): array
    {
        return SpaceOccupancy::query()
            ->where('space_id', $space->id)
            ->whereBetween('occupied_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('unit')
            ->get(['occupied_date', 'unit'])
            ->groupBy(fn (SpaceOccupancy $o) => $o->occupied_date->toDateString())
            ->map(fn ($rows) => $rows->pluck('unit')->all())
            ->all();
    }

    public static function takenOn(Space $space, CarbonInterface|string $date): array
    {
        return SpaceOccupancy::query()
            ->where('space_id', $space->id)
            ->whereDate('occupied_date', $date instanceof CarbonInterface ? $date->toDateString() : $date)
            ->orderBy('unit')
            ->pluck('unit')
            ->all();
    }

    /**
     * Spaces that cannot take any more bookings on the date (used by the search date filter).
     * Only spaces with at least one taken unit that day can be full, so this stays small.
     *
     * @return int[]
     */
    public static function fullSpaceIds(CarbonInterface|string $date): array
    {
        $date = $date instanceof CarbonInterface ? $date->toDateString() : $date;

        $taken = SpaceOccupancy::query()
            ->whereDate('occupied_date', $date)
            ->get(['space_id', 'unit'])
            ->groupBy('space_id')
            ->map(fn ($rows) => $rows->pluck('unit')->all());

        if ($taken->isEmpty()) {
            return [];
        }

        return Space::query()
            ->whereIn('id', $taken->keys())
            ->with(['slots' => fn ($q) => $q->where('is_active', true)])
            ->get()
            ->filter(fn (Space $space) => $space->dayStatus($taken[$space->id]) === 'full')
            ->modelKeys();
    }
}

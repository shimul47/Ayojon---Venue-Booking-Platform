<?php

namespace App\Support;

use App\Models\Space;
use Carbon\CarbonImmutable;

/**
 * One month of availability for one space, as weeks of days (weeks start on Saturday, as in Bangladesh).
 * Used by the owner calendar and the public venue page.
 */
class AvailabilityCalendar
{
    public const MONTHS_AHEAD = 12;

    public const WEEKDAYS = ['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'];

    /** "2026-12" from the query string, kept between this month and MONTHS_AHEAD months from now. */
    public static function month(mixed $value): CarbonImmutable
    {
        $first = CarbonImmutable::today()->startOfMonth();
        $month = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value)
            ? CarbonImmutable::createFromFormat('!Y-m', $value)
            : $first;

        return $month->between($first, $first->addMonths(self::MONTHS_AHEAD)) ? $month : $first;
    }

    /**
     * @return array{month: CarbonImmutable, prev: ?string, next: ?string, weeks: array<int, array<int, array>>}
     */
    public static function build(Space $space, CarbonImmutable $month): array
    {
        $space->loadMissing(['slots' => fn ($q) => $q->where('is_active', true)]);

        $start = $month->startOfMonth()->startOfWeek(CarbonImmutable::SATURDAY);
        $end = $month->endOfMonth()->endOfWeek(CarbonImmutable::FRIDAY);
        $taken = Occupancy::takenBetween($space, $start, $end);
        $today = CarbonImmutable::today();
        $weekend = Settings::weekendDays();

        $weeks = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $units = $taken[$day->toDateString()] ?? [];
            $weeks[intdiv((int) round($start->diffInDays($day)), 7)][] = [
                'date' => $day,
                'in_month' => $day->month === $month->month,
                'past' => $day->lt($today),
                'weekend' => in_array($day->dayOfWeek, $weekend, true),
                'status' => $space->dayStatus($units),
                'note' => $space->availabilityNote($units),
            ];
        }

        $first = $today->startOfMonth();

        return [
            'month' => $month,
            'prev' => $month->gt($first) ? $month->subMonth()->format('Y-m') : null,
            'next' => $month->lt($first->addMonths(self::MONTHS_AHEAD)) ? $month->addMonth()->format('Y-m') : null,
            'weeks' => array_values($weeks),
        ];
    }
}

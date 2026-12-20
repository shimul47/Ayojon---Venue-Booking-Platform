<?php

namespace App\Support;

use App\Models\PlatformSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Read-only access to platform_settings, cached until a setting changes.
 * Business rules (commission, time windows, weekend days...) must come from here, never be hard-coded.
 */
class Settings
{
    private const CACHE_KEY = 'platform_settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        return static::all()[$key] ?? $default;
    }

    /** @return array<string, mixed> key => typed value */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => PlatformSetting::all()
            ->mapWithKeys(fn (PlatformSetting $s) => [$s->key => $s->typedValue()])
            ->all());
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Commission % of the total booking price; the owner pays it separately (not taken from the down payment). */
    public static function commissionRate(): float
    {
        return (float) static::get('commission_rate', 5);
    }

    public static function commissionDueDays(): int
    {
        return (int) static::get('commission_due_days_after_event', 7);
    }

    /** The day an owner's payout becomes ready. */
    public static function payoutReleaseDate(CarbonInterface $eventDate): CarbonInterface
    {
        return static::get('payout_release_trigger', 'after_event') === 'on_confirmation'
            ? today()
            : $eventDate->copy()->addDays((int) static::get('payout_release_days_after_event', 1));
    }

    public static function ownerResponseHours(): int
    {
        return (int) static::get('owner_response_hours', 24);
    }

    public static function paymentWindowHours(): int
    {
        return (int) static::get('payment_window_hours', 12);
    }

    /** @return int[] 0 = Sunday ... 6 = Saturday (same as Carbon's dayOfWeek) */
    public static function weekendDays(): array
    {
        return array_map('intval', static::get('weekend_days', [5, 6]));
    }

    /** e.g. "Fri, Sat" */
    public static function weekendLabel(): string
    {
        $names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

        return collect(static::weekendDays())->sort()->map(fn (int $d) => $names[$d] ?? '?')->implode(', ');
    }

    public static function occupancyUnitMinutes(): int
    {
        return (int) static::get('occupancy_unit_minutes', 30);
    }

    public static function supportEmail(): ?string
    {
        return static::get('support_email');
    }

    public static function currency(): string
    {
        return (string) static::get('currency', 'BDT');
    }
}

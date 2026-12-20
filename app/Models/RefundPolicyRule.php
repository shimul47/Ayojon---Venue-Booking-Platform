<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable(['min_days_before', 'refund_percent', 'label', 'is_active'])]
class RefundPolicyRule extends Model
{
    protected function casts(): array
    {
        return ['refund_percent' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderByDesc('min_days_before');
    }

    /**
     * How much of the down payment goes back when cancelling this many days before the event.
     *
     * @param  Collection<int, self>  $rules
     */
    public static function percentFor(int $days, Collection $rules): float
    {
        return (float) ($rules->sortByDesc('min_days_before')->first(fn (self $rule) => $rule->min_days_before <= $days)?->refund_percent ?? 0);
    }

    /** The current policy, to keep with a new booking. */
    public static function snapshot(): array
    {
        return static::active()->get(['min_days_before', 'refund_percent', 'label'])->toArray();
    }

    /** @param  array<int, float>  $percents  days before the event => refund in percent */
    public static function replaceAll(array $percents): void
    {
        $percents += [0 => 0.0]; // after the last rule there is no refund
        krsort($percents);
        DB::transaction(function () use ($percents) {
            static::query()->delete();
            $above = null;
            foreach ($percents as $days => $percent) {
                static::create(['min_days_before' => $days, 'refund_percent' => $percent, 'label' => self::labelFor($days, $above), 'is_active' => true]);
                $above = $days;
            }
        });
    }

    /** @param  ?int  $above  the next higher number of days */
    private static function labelFor(int $days, ?int $above): string
    {
        $unit = fn (int $n) => $n === 1 ? 'day' : 'days';

        return match (true) {
            $above === null => $days === 0 ? 'Any time before the event' : "$days or more days before the event",
            $days === 0 => "Less than $above {$unit($above)} before the event",
            $days === $above - 1 => "$days {$unit($days)} before the event",
            default => "$days to ".($above - 1).' days before the event',
        };
    }

    public function sentence(): string
    {
        $percent = rtrim(rtrim((string) $this->refund_percent, '0'), '.');

        return ($this->label ?? $this->min_days_before.'+ days before the event').': '
            .($percent === '0' ? 'no refund' : $percent.'% of the down payment back');
    }
}

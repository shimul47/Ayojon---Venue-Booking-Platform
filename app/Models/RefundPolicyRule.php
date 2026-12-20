<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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

    /** How much of the down payment goes back when cancelling this many days before the event. */
    public static function percentFor(int $days): float
    {
        return (float) (static::active()->where('min_days_before', '<=', $days)->first()?->refund_percent ?? 0);
    }

    public function sentence(): string
    {
        $percent = rtrim(rtrim((string) $this->refund_percent, '0'), '.');

        return ($this->label ?? $this->min_days_before.'+ days before the event').': '
            .($percent === '0' ? 'no refund' : $percent.'% of the down payment back');
    }
}

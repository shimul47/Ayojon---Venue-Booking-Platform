<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What an owner owes us for one completed booking made before 21 Dec 2026. Newer bookings have their commission
 * kept from the down payment, so they get none. While one is overdue, the owner's venues are hidden.
 */
#[Fillable(['owner_id', 'amount', 'due_on', 'reference'])]
class Commission extends Model
{
    protected $attributes = ['status' => 'unpaid', 'attempt' => 1];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => CommissionStatus::class,
            'due_on' => 'date',
            'paid_at' => 'datetime',
            'checked_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function scopeUnpaid(Builder $query): void
    {
        $query->where('commissions.status', CommissionStatus::Unpaid);
    }

    /** The due date itself is still in time. */
    public function scopeOverdue(Builder $query): void
    {
        $query->unpaid()->whereDate('commissions.due_on', '<', today());
    }

    public function isOverdue(): bool
    {
        return $this->status === CommissionStatus::Unpaid && $this->due_on->lt(today());
    }

    /** When the event is over. */
    public static function createFor(Booking $booking): void
    {
        if ($booking->commissionOwed() > 0) {
            $booking->commission()->firstOrCreate([], [
                'owner_id' => $booking->venue->owner_id,
                'amount' => $booking->commissionOwed(),
                'due_on' => $booking->booking_date->copy()->addDays(Settings::commissionDueDays()),
                'reference' => 'CM-'.Str::upper(Str::random(16)),
            ]);
        }
    }

    /** Paid or waived. Close the Stripe page first (PayCommission::close). */
    public function settle(CommissionStatus $status, array $details): bool
    {
        return DB::transaction(function () use ($status, $details): bool {
            $locked = static::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CommissionStatus::Unpaid) {
                return false;
            }
            $locked->forceFill(['status' => $status, 'session_id' => null, ...$details])->save();
            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}

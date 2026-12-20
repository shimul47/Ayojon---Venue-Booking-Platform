<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\ExpiryReason;
use App\Enums\PaymentStatus;
use App\Notifications\BookingUpdate;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'user_id', 'venue_id', 'space_id', 'slot_id', 'booking_date', 'start_time', 'end_time', 'is_full_day',
    'guest_count', 'event_type', 'customer_note', 'is_weekend', 'unit_price', 'billable_units', 'total_price',
    'commission_rate', 'commission_amount', 'down_payment_amount', 'coupon_id', 'coupon_discount',
    'amount_paid_online', 'owner_payout_amount', 'balance_due_at_venue', 'respond_by', 'refund_rules',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'is_full_day' => 'boolean',
            'is_weekend' => 'boolean',
            'unit_price' => 'decimal:2',
            'billable_units' => 'decimal:2',
            'total_price' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'down_payment_amount' => 'decimal:2',
            'coupon_discount' => 'decimal:2',
            'amount_paid_online' => 'decimal:2',
            'owner_payout_amount' => 'decimal:2',
            'balance_due_at_venue' => 'decimal:2',
            'status' => BookingStatus::class,
            'expiry_reason' => ExpiryReason::class,
            'respond_by' => 'datetime',
            'approved_at' => 'datetime',
            'pay_by' => 'datetime',
            'confirmed_at' => 'datetime',
            'rejected_at' => 'datetime',
            'expired_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'balance_paid_at' => 'datetime',
            'refund_rules' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withTrashed();
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class)->withTrashed();
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(SpaceSlot::class, 'slot_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class)->orderBy('id');
    }

    /** Attempts to pay the down payment online. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** The commission we keep from the down payment: all of it for new bookings, 0 for those made before 21 Dec 2026. */
    public function commissionWithheld(): float
    {
        return round((float) $this->down_payment_amount - (float) $this->owner_payout_amount, 2);
    }

    /** The part of the commission the owner still pays after the event: only for bookings made before 21 Dec 2026. */
    public function commissionOwed(): float
    {
        return max(0, round((float) $this->commission_amount - $this->commissionWithheld(), 2));
    }

    /** What we pay the owner; made when the booking is confirmed. */
    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class);
    }

    /** What the owner pays us; made when the event is over. */
    public function commission(): HasOne
    {
        return $this->hasOne(Commission::class);
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(SpaceOccupancy::class);
    }

    /** Bookings of the owner's venues. */
    public function scopeForOwner(Builder $query, User $owner): void
    {
        $query->whereHas('venue', fn (Builder $venue) => $venue->withTrashed()->where('owner_id', $owner->id));
    }

    public function timeLabel(): string
    {
        if ($this->is_full_day) {
            return 'Full day';
        }

        $range = time_label($this->start_time).' – '.time_label($this->end_time);

        return match (true) {
            $this->slot_id !== null => ($this->slot?->name ? $this->slot->name.', ' : '').$range,
            default => $range.' ('.rtrim(rtrim((string) $this->billable_units, '0'), '.').' h)',
        };
    }

    public function whenLabel(): string
    {
        return $this->booking_date->format('D, j M Y').' · '.$this->timeLabel();
    }

    public function startsAt(): Carbon
    {
        return $this->booking_date->copy()->setTimeFromTimeString($this->start_time);
    }

    public function approve(User $owner): bool
    {
        if ($this->status === BookingStatus::Pending && $this->respond_by->isPast()) {
            $this->expire(ExpiryReason::OwnerNoResponse);

            return false;
        }

        $payBy = now()->addHours(Settings::paymentWindowHours());
        $changed = $this->transition(BookingStatus::Approved, [BookingStatus::Pending], $owner, null, [
            'approved_at' => now(),
            'pay_by' => $payBy->min($this->startsAt()), // never later than the event itself
        ]);

        $changed && $this->customer->notify(new BookingUpdate($this, 'approved'));

        return $changed;
    }

    public function reject(User $owner, string $reason): bool
    {
        $changed = $this->transition(BookingStatus::Rejected, [BookingStatus::Pending], $owner, $reason, [
            'rejected_at' => now(),
            'rejection_reason' => $reason,
        ]);

        $changed && $this->customer->notify(new BookingUpdate($this, 'rejected'));

        return $changed;
    }

    /** The down payment is settled. Call notifyConfirmed() once the surrounding transaction is done. */
    public function confirm(string $note): bool
    {
        return DB::transaction(function () use ($note): bool {
            $changed = $this->transition(BookingStatus::Confirmed, [BookingStatus::Approved], null, $note, ['confirmed_at' => now()]);
            if ($changed) {
                Payout::createFor($this);
                Lead::booked($this);
            }

            return $changed;
        });
    }

    /**
     * A payment page is open, so the customer may have paid, or be paying right now.
     * Stripe closes the page at the deadline, or 35 minutes after it was opened; payments:check then notices that.
     * If Stripe can't be reached, gives up a day after the deadline.
     */
    public function mayStillBePaid(): bool
    {
        return $this->status === BookingStatus::Approved
            && $this->pay_by->gt(now()->subDay())
            && $this->payments()->open()->exists();
    }

    public function notifyConfirmed(): void
    {
        $this->customer->notify(new BookingUpdate($this, 'confirmed'));
        $this->venue->owner->notify(new BookingUpdate($this, 'confirmed'));
    }

    /** Customer cancels before paying. For a paid booking see RefundPayment::cancelBooking(). */
    public function cancel(User $by, ?string $reason): bool
    {
        $changed = $this->transition(BookingStatus::Cancelled, [BookingStatus::Pending, BookingStatus::Approved], $by, $reason, [
            'cancelled_at' => now(),
            'cancelled_by' => $by->id,
            'cancellation_reason' => $reason,
        ]);

        $changed && $this->venue->owner->notify(new BookingUpdate($this, 'cancelled'));

        return $changed;
    }

    /** The refund policy this booking was made with, so a later change of the policy doesn't touch it. */
    public function refundRules(): Collection
    {
        return $this->refund_rules === null
            ? RefundPolicyRule::active()->get()
            : collect($this->refund_rules)->map(fn (array $rule) => new RefundPolicyRule($rule));
    }

    /**
     * What the customer gets back when they cancel the paid booking now.
     *
     * @return array{days: int, percent: float, paisa: int} the amount in paisa
     */
    public function refundOffer(): array
    {
        $days = max(0, (int) today()->diffInDays($this->booking_date));
        $percent = RefundPolicyRule::percentFor($days, $this->refundRules());
        $paisa = $this->payments()->where('status', PaymentStatus::Completed)->get()
            ->sum(fn (Payment $payment) => self::percentOf($payment->refundablePaisa(), $percent));

        return ['days' => $days, 'percent' => $percent, 'paisa' => $paisa];
    }

    public static function percentOf(int $paisa, float $percent): int
    {
        return (int) round($paisa * $percent / 100);
    }

    /** Only through RefundPayment::cancelBooking(), which also refunds. Call notifyCancelled() afterwards. */
    public function cancelPaid(User $by, ?string $reason): bool
    {
        return $this->startsAt()->isFuture()
            && $this->transition(BookingStatus::Cancelled, [BookingStatus::Confirmed], $by, $reason, [
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancellation_reason' => $reason,
            ]);
    }

    public function notifyCancelled(): void
    {
        $this->venue->owner->notify(new BookingUpdate($this, 'cancelled'));
        if ($this->cancelled_by !== $this->user_id) {
            $this->customer->notify(new BookingUpdate($this, 'cancelled'));
        }
    }

    /** Run by the scheduler: no answer from the owner, or no payment from the customer. */
    public function expire(ExpiryReason $reason): bool
    {
        $from = $reason === ExpiryReason::OwnerNoResponse ? BookingStatus::Pending : BookingStatus::Approved;

        $changed = $this->transition(BookingStatus::Expired, [$from], null, $reason->label(), [
            'expired_at' => now(),
            'expiry_reason' => $reason,
        ]);

        if ($changed) {
            $this->customer->notify(new BookingUpdate($this, 'expired'));
            $this->venue->owner->notify(new BookingUpdate($this, 'expired'));
        }

        return $changed;
    }

    /** Run by the scheduler the day after the event. */
    public function complete(): bool
    {
        return DB::transaction(function (): bool {
            $changed = $this->transition(BookingStatus::Completed, [BookingStatus::Confirmed], null, null, ['completed_at' => now()]);
            $changed && Commission::createFor($this);

            return $changed;
        });
    }

    /** The owner received the rest of the price at the venue. */
    public function markBalancePaid(User $owner): bool
    {
        return DB::transaction(function () use ($owner) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();
            if (! in_array($locked->status, [BookingStatus::Confirmed, BookingStatus::Completed], true) || $locked->balance_status === 'paid') {
                return false;
            }

            $locked->forceFill(['balance_status' => 'paid', 'balance_paid_at' => now()])->save();
            $locked->histories()->create([
                'from_status' => $locked->status->value, 'to_status' => $locked->status->value,
                'changed_by' => $owner->id, 'note' => 'Balance of '.taka($locked->balance_due_at_venue).' received at the venue',
            ]);
            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** @param  BookingStatus[]  $from */
    private function transition(BookingStatus $to, array $from, ?User $by, ?string $note, array $changes): bool
    {
        return DB::transaction(function () use ($to, $from, $by, $note, $changes) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();
            // The customer paid, but the payment needs a manual check: the booking may only become confirmed.
            $inReview = $locked->status === BookingStatus::Approved && $to !== BookingStatus::Confirmed
                && $locked->payments()->inReview()->exists();

            if ($inReview || ! in_array($locked->status, $from, true)) {
                $this->setRawAttributes($locked->getAttributes(), true);

                return false;
            }

            $previous = $locked->status;
            $locked->forceFill(['status' => $to, ...$changes])->save();

            if (! $to->holdsSpace()) {
                $locked->occupancies()->delete(); // the date/time is free again
            }

            $locked->histories()->create([
                'from_status' => $previous->value,
                'to_status' => $to->value,
                'changed_by' => $by?->id,
                'note' => $note,
            ]);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** "AJ-2026-000123" */
    public static function codeFor(int $id, ?CarbonInterface $at = null): string
    {
        return sprintf('AJ-%d-%06d', ($at ?? now())->year, $id);
    }
}

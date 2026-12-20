<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** One attempt to pay a booking's down payment online. */
#[Fillable(['gateway', 'invoice_number', 'amount'])]
class Payment extends Model
{
    protected $attributes = ['status' => 'initiated'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'checked_at' => 'datetime',
            'paid_at' => 'datetime',
            'needs_attention' => 'boolean',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    /** What can still be sent back, in paisa. Failed refunds don't count: that money is still here. */
    public function refundablePaisa(): int
    {
        if (! $this->status->isSettled() || $this->gateway_trx_id === null) {
            return 0;
        }
        $refunded = $this->refunds()->where('status', '!=', RefundStatus::Failed)->get()->sum(fn (Refund $refund) => $refund->paisa());

        return max(0, $this->paisa() - $refunded);
    }

    /** An approved booking is still waiting, so this payment in review can confirm it. */
    public function canBeAccepted(): bool
    {
        return $this->status === PaymentStatus::Review && $this->needs_attention
            && $this->booking->status === BookingStatus::Approved && $this->refundablePaisa() > 0;
    }

    public function acceptForBooking(): bool
    {
        $booking = DB::transaction(function (): ?Booking {
            $locked = $this->lockWithBooking();
            if (! $locked->canBeAccepted() || ! $locked->booking->confirm('Down payment checked by '.config('app.name'))) {
                return null;
            }
            $locked->forceFill(['status' => PaymentStatus::Completed, 'failure_reason' => null, 'needs_attention' => false])->save();

            return $locked->booking;
        });
        $booking?->notifyConfirmed();

        return $booking !== null;
    }

    /** A payment in review for an approved booking needs a real answer: confirm the booking or refund the money. */
    public function canBeMarkedHandled(): bool
    {
        return $this->needs_attention
            && ! ($this->status === PaymentStatus::Review && $this->booking->status === BookingStatus::Approved);
    }

    public function markHandled(): bool
    {
        return DB::transaction(function (): bool {
            $locked = $this->lockWithBooking();

            return $locked->canBeMarkedHandled() && $locked->forceFill(['needs_attention' => false])->save();
        });
    }

    /** Why an admin has to look at it. */
    public function attentionReason(): string
    {
        $last = $this->refunds->last();

        return $last?->status === RefundStatus::Failed
            ? 'A refund of '.taka($last->amount).' failed'
            : ($this->failure_reason ?? 'Please check this payment');
    }

    /** Always the booking first, like Booking::transition(). */
    private function lockWithBooking(): self
    {
        $booking = Booking::whereKey($this->booking_id)->lockForUpdate()->firstOrFail();

        return static::whereKey($this->id)->lockForUpdate()->firstOrFail()->setRelation('booking', $booking);
    }

    /** Stripe counts in the smallest unit: ৳9,000.00 is 900000. */
    public function paisa(): int
    {
        return (int) round((float) $this->amount * 100);
    }

    /** The payment page was opened and the result isn't known yet. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', PaymentStatus::Initiated);
    }

    /** Paid, but the booking couldn't take it and no admin has decided what to do yet. */
    public function scopeInReview(Builder $query): void
    {
        $query->where('status', PaymentStatus::Review)->where('needs_attention', true);
    }
}

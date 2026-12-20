<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\CouponType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A discount on the down payment. The platform pays for it; the owner's payout never changes. */
#[Fillable([
    'code', 'description', 'type', 'value', 'max_discount', 'min_booking_total', 'venue_id', 'category_id',
    'starts_on', 'ends_on', 'usage_limit', 'per_customer_limit', 'is_active',
])]
class Coupon extends Model
{
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'min_booking_total' => 'decimal:2',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VenueCategory::class, 'category_id');
    }

    /** Bookings that use up the coupon. Expired and cancelled ones give their use back. */
    public function uses(): HasMany
    {
        return $this->hasMany(Booking::class)
            ->whereIn('status', [BookingStatus::Approved, BookingStatus::Confirmed, BookingStatus::Completed]);
    }

    public function discountFor(Booking $booking): float
    {
        $downPayment = (float) $booking->down_payment_amount;
        $discount = $this->type === CouponType::Percent
            ? round($downPayment * (float) $this->value / 100, 2)
            : (float) $this->value;

        if ($this->max_discount !== null) {
            $discount = min($discount, (float) $this->max_discount);
        }

        return min($discount, $downPayment);
    }

    /** Why the booking can't use this coupon, or null when it can. */
    public function problemFor(Booking $booking): ?string
    {
        $otherUses = fn (): HasMany => $this->uses()->whereKeyNot($booking->id);

        return match (true) {
            ! $this->is_active => 'This coupon is not active.',
            $this->starts_on !== null && $this->starts_on->gt(today()) => 'This coupon can be used from '.$this->starts_on->format('j M Y').'.',
            $this->ends_on !== null && $this->ends_on->lt(today()) => 'This coupon has expired.',
            $this->min_booking_total !== null && (float) $booking->total_price < (float) $this->min_booking_total => 'This coupon needs a booking of at least '.taka($this->min_booking_total).'.',
            $this->venue_id !== null && $this->venue_id !== $booking->venue_id,
            $this->category_id !== null && $this->category_id !== $booking->venue->category_id => 'This coupon is not for this venue.',
            $this->usage_limit !== null && $otherUses()->count() >= $this->usage_limit => 'This coupon has been used up.',
            $this->per_customer_limit !== null && $otherUses()->where('user_id', $booking->user_id)->count() >= $this->per_customer_limit => 'You have already used this coupon.',
            default => null,
        };
    }

    public function valueLabel(): string
    {
        if ($this->type === CouponType::Fixed) {
            return taka($this->value).' off';
        }

        return rtrim(rtrim((string) $this->value, '0'), '.').'% off'
            .($this->max_discount !== null ? ' (up to '.taka($this->max_discount).')' : '');
    }
}

<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** The payment page was opened and the result isn't known yet. */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', PaymentStatus::Initiated);
    }

    public function scopeInReview(Builder $query): void
    {
        $query->where('status', PaymentStatus::Review);
    }
}

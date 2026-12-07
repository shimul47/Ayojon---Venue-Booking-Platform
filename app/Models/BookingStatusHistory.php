<?php

namespace App\Models;

use App\Enums\BookingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['from_status', 'to_status', 'changed_by', 'note'])]
class BookingStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }

    /** "Request sent", "Approved", "Balance received"… */
    public function label(): string
    {
        if ($this->from_status === null) {
            return 'Request sent';
        }
        if ($this->from_status === $this->to_status) {
            return 'Balance received';
        }

        return BookingStatus::from($this->to_status)->label();
    }
}

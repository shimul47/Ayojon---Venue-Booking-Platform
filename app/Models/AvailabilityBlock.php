<?php

namespace App\Models;

use App\Support\Occupancy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A date r a time range on a date the owner reserved */
#[Fillable(['space_id', 'block_date', 'start_time', 'end_time', 'reason', 'created_by'])]
class AvailabilityBlock extends Model
{
    protected static function booted(): void
    {
        static::deleting(fn (AvailabilityBlock $block) => $block->occupancies()->delete());
    }

    protected function casts(): array
    {
        return ['block_date' => 'date'];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function occupancies(): HasMany
    {
        return $this->hasMany(SpaceOccupancy::class, 'block_id');
    }

    public function isWholeDay(): bool
    {
        return $this->start_time === null;
    }

    /** The units this block covers. */
    public function units(): array
    {
        return $this->isWholeDay() ? Occupancy::wholeDay() : Occupancy::units($this->start_time, $this->end_time);
    }

    public function timeLabel(): string
    {
        return $this->isWholeDay() ? 'Whole day' : time_label($this->start_time).' – '.time_label($this->end_time);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'start_time', 'end_time', 'price', 'weekend_price', 'is_active', 'sort_order'])]
class SpaceSlot extends Model
{
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'weekend_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }
}

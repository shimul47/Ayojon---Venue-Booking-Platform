<?php

namespace App\Models;

use App\Enums\BookingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['city_id', 'area', 'category_id', 'guest_count', 'min_budget', 'max_budget', 'booking_mode', 'event_type', 'amenity_ids', 'is_active'])]
class CustomerPreset extends Model
{
    public const EVENT_TYPES = [
        'wedding' => 'Wedding reception',
        'holud' => 'Gaye holud',
        'birthday' => 'Birthday',
        'corporate' => 'Corporate event',
        'other' => 'Other',
    ];

    protected function casts(): array
    {
        return [
            'min_budget' => 'decimal:2',
            'max_budget' => 'decimal:2',
            'booking_mode' => BookingMode::class,
            'amenity_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The preset as search filters, in the same shape as the search form sends them. */
    public function toQuery(): array
    {
        return array_filter([
            'city' => $this->city_id,
            'area' => $this->area,
            'category' => $this->category_id,
            'guests' => $this->guest_count,
            'min_budget' => $this->min_budget !== null ? (int) $this->min_budget : null,
            'max_budget' => $this->max_budget !== null ? (int) $this->max_budget : null,
            'mode' => $this->booking_mode?->value,
            'amenities' => $this->amenity_ids ?: null,
        ], fn ($value) => $value !== null && $value !== '');
    }
}

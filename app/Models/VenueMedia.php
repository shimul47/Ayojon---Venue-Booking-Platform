<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable(['venue_id', 'space_id', 'type', 'path', 'thumbnail_path', 'caption', 'is_cover', 'sort_order'])]
class VenueMedia extends Model
{
    protected $table = 'venue_media';

    protected static function booted(): void
    {
        // Remove the file from storage when the record is deleted.
        static::deleted(fn (VenueMedia $media) => Storage::disk('public')->delete(array_filter([$media->path, $media->thumbnail_path])));
    }

    protected function casts(): array
    {
        return ['is_cover' => 'boolean'];
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function isVideo(): bool
    {
        return $this->type === 'video';
    }
}

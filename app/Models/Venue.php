<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Enums\VenueStatus;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

#[Fillable(['owner_id', 'category_id', 'city_id', 'name', 'description', 'address', 'area', 'latitude', 'longitude', 'contact_phone', 'contact_email', 'house_rules'])]
class Venue extends Model
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (Venue $venue) {
            $venue->slug ??= static::uniqueSlug($venue->name);
        });
    }

    protected function casts(): array
    {
        return [
            'status' => VenueStatus::class,
            'reviewed_at' => 'datetime',
            'commission_rate_override' => 'decimal:2',
            'avg_rating' => 'decimal:2',
            'is_featured' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VenueCategory::class, 'category_id');
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function amenities(): BelongsToMany
    {
        return $this->belongsToMany(Amenity::class);
    }

    public function spaces(): HasMany
    {
        return $this->hasMany(Space::class)->orderBy('sort_order')->orderBy('id')->chaperone(); // a space knows its venue without another query
    }

    /** Photos and videos; the cover first, then in the owner's order. */
    public function media(): HasMany
    {
        return $this->hasMany(VenueMedia::class)->orderByDesc('is_cover')->orderBy('sort_order')->orderBy('id');
    }

    public function cover(): HasOne
    {
        return $this->hasOne(VenueMedia::class)->where('is_cover', true);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /** Average and number of the visible reviews; search sorts and filters by them. Review locks the venue first. */
    public function refreshRating(): void
    {
        $rating = $this->reviews()->visible()->toBase()->lockForUpdate()->selectRaw('count(*) as total, avg(rating) as average')->first();
        // toBase() keeps updated_at: the owner changed nothing.
        static::withTrashed()->whereKey($this->id)->toBase()->update([
            'review_count' => $rating->total, 'avg_rating' => round((float) $rating->average, 2),
        ]);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** Approved, the owner isn't suspended and has no overdue commission. */
    public function scopePubliclyVisible(Builder $query): void
    {
        $query->where('venues.status', VenueStatus::Approved)
            ->whereHas('owner', fn (Builder $owner) => $owner->where('status', UserStatus::Active)
                ->whereDoesntHave('commissions', fn (Builder $commission) => $commission->overdue()));
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === VenueStatus::Approved && $this->owner?->status === UserStatus::Active
            && $this->owner->commissions()->overdue()->doesntExist();
    }

    public function commissionRate(): float
    {
        return $this->commission_rate_override !== null
            ? (float) $this->commission_rate_override
            : Settings::commissionRate();
    }

    public function markChangedByOwner(): void
    {
        if ($this->status === VenueStatus::Approved) {
            $this->status = VenueStatus::Pending;
            $this->save();
        }
    }

    public function submissionProblems(): array
    {
        $problems = [];

        if (! in_array($this->status, [VenueStatus::Draft, VenueStatus::Rejected], true)) {
            $problems[] = 'Only draft or rejected venues can be submitted.';
        }
        if (! $this->spaces()->where('is_active', true)->exists()) {
            $problems[] = 'Add at least one active space.';
        }
        if (! $this->media()->where('type', 'image')->exists()) {
            $problems[] = 'Upload at least one photo.';
        }

        return $problems;
    }

    public function submitForApproval(): void
    {
        $this->forceFill(['status' => VenueStatus::Pending, 'rejection_reason' => null])->save();
    }

    public function approve(User $admin): void
    {
        $this->moderate(VenueStatus::Approved, $admin, from: [VenueStatus::Pending], action: 'venue.approved');
        Prospect::venuePublished($this);
    }

    public function reject(User $admin, string $reason): void
    {
        $this->moderate(VenueStatus::Rejected, $admin, from: [VenueStatus::Pending], action: 'venue.rejected', reason: $reason);
    }

    public function suspend(User $admin, string $reason): void
    {
        $this->moderate(VenueStatus::Suspended, $admin, from: [VenueStatus::Approved], action: 'venue.suspended', reason: $reason);
    }

    public function reactivate(User $admin): void
    {
        $this->moderate(VenueStatus::Approved, $admin, from: [VenueStatus::Suspended], action: 'venue.reactivated');
    }

    /** @param  VenueStatus[]  $from */
    private function moderate(VenueStatus $to, User $admin, array $from, string $action, ?string $reason = null): void
    {
        abort_unless(in_array($this->status, $from, true), 422, 'This venue is '.strtolower($this->status->label()).' and cannot be changed this way.');

        $this->forceFill([
            'status' => $to,
            'rejection_reason' => $reason, // shown to the owner; cleared on approval
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ])->save();

        ActivityLog::record($action, $this, array_filter(['reason' => $reason, 'venue' => $this->name]));
    }

    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject')->latest('id');
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'venue';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}

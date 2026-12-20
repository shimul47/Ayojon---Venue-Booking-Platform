<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\LeadStatus;
use App\Models\Concerns\IsLead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An owner's lead: a customer who wrote about a venue but hasn't booked it. */
class Lead extends Model
{
    use IsLead;

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function scopeForOwner(Builder $query, User $owner): void
    {
        $query->whereHas('conversation', fn (Builder $conversation) => $conversation->forOwner($owner));
    }

    /** The customer wrote. Someone who was lost is interested again. */
    public static function customerWrote(Conversation $conversation): void
    {
        $lead = $conversation->lead()->first();
        if ($lead?->status === LeadStatus::Lost) {
            $lead->moveTo(LeadStatus::New);
        }
        $hasBooked = fn () => $conversation->bookings()->whereIn('status', [...BookingStatus::open(), BookingStatus::Completed])->exists();
        if (! $lead && ! $hasBooked()) {
            $conversation->lead()->create();
        }
    }

    public static function ownerWrote(Conversation $conversation): void
    {
        $conversation->lead()->where('status', LeadStatus::New)->first()?->moveTo(LeadStatus::Contacted);
    }

    /** The customer's booking is confirmed. */
    public static function booked(Booking $booking): void
    {
        static::whereHas('conversation', fn (Builder $q) => $q->where('venue_id', $booking->venue_id)->where('customer_id', $booking->user_id))
            ->first()?->moveTo(LeadStatus::Converted);
    }
}

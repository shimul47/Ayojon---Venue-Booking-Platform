<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/** The chat between a customer and the owner of one venue. No emails, only unread counts. */
#[Fillable(['venue_id', 'customer_id'])]
class Conversation extends Model
{
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id')->withTrashed();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function lead(): HasOne
    {
        return $this->hasOne(Lead::class);
    }

    /** The customer's bookings at this venue: a message can be about one of them. */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'venue_id', 'venue_id')->where('user_id', $this->customer_id)->latest('id');
    }

    public function scopeForOwner(Builder $query, User $owner): void
    {
        $query->whereHas('venue', fn (Builder $venue) => $venue->withTrashed()->where('owner_id', $owner->id));
    }

    public function scopeFor(Builder $query, User $user): void
    {
        $user->isOwner() ? $query->forOwner($user) : $query->where('customer_id', $user->id);
    }

    /** Adds "unread": messages of the other side this user hasn't seen. */
    public function scopeWithUnread(Builder $query, User $user): void
    {
        $query->withCount(['messages as unread' => fn (Builder $message) => self::unseen($message, $user)]);
    }

    public static function unreadFor(User $user): int
    {
        return self::unseen(Message::query()->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->when($user->isOwner(),
                fn ($q) => $q->join('venues', 'venues.id', '=', 'conversations.venue_id')->where('venues.owner_id', $user->id),
                fn ($q) => $q->where('conversations.customer_id', $user->id)), $user)->count();
    }

    private static function unseen(Builder $messages, User $user): Builder
    {
        return $messages->where('messages.from_customer', $user->isOwner())
            ->whereColumn('messages.id', '>', $user->isOwner() ? 'conversations.owner_read_id' : 'conversations.customer_read_id');
    }

    public static function between(Venue $venue, User $customer): self
    {
        return static::firstOrNew(['venue_id' => $venue->id, 'customer_id' => $customer->id]);
    }

    public function send(User $sender, string $body, ?Booking $booking): Message
    {
        // Both may write the very first message at the same moment; the unique key keeps it one conversation.
        // Before the transaction: there the lock must be the first query, or the lead is read as it was before waiting.
        $conversation = $this->exists ? $this : static::createOrFirst(['venue_id' => $this->venue_id, 'customer_id' => $this->customer_id]);

        return DB::transaction(function () use ($conversation, $sender, $body, $booking): Message {
            $locked = static::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $fromCustomer = $sender->id === $locked->customer_id;

            $message = $locked->messages()->create(['from_customer' => $fromCustomer, 'booking_id' => $booking?->id, 'body' => $body]);
            $locked->forceFill(['last_message_at' => $message->created_at])->save();
            $fromCustomer ? Lead::customerWrote($locked) : Lead::ownerWrote($locked);

            return $message;
        });
    }

    public function markRead(User $user, int $messageId): void
    {
        $column = $user->isOwner() ? 'owner_read_id' : 'customer_read_id';
        static::whereKey($this->id)->where($column, '<', $messageId)->toBase()->update([$column => $messageId]);
    }
}

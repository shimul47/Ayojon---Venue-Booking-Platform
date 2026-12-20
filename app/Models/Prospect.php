<?php

namespace App\Models;

use App\Enums\LeadStatus;
use App\Models\Concerns\IsLead;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ayojon's own lead: a venue business without a published venue. Added when an owner signs up, or by an admin
 * when a business contacts us. Converted when the owner's first venue is approved.
 */
#[Fillable(['user_id', 'business_name', 'contact_name', 'phone', 'email', 'city_id'])]
class Prospect extends Model
{
    use IsLead;

    /** @return BelongsTo<User, $this> the owner account, if they signed up */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** With an account, the owner's current details count. */
    public function name(): string
    {
        return $this->user?->ownerProfile?->business_name ?? $this->user?->name ?? $this->business_name ?? 'Unknown business';
    }

    /** @return array<string, ?string> */
    public function contact(): array
    {
        return $this->user
            ? ['name' => $this->user->name, 'phone' => $this->user->ownerProfile?->business_phone ?? $this->user->phone, 'email' => $this->user->email]
            : ['name' => $this->contact_name, 'phone' => $this->phone, 'email' => $this->email];
    }

    public static function venuePublished(Venue $venue): void
    {
        static::where('user_id', $venue->owner_id)->where('status', '!=', LeadStatus::Converted)->first()?->moveTo(LeadStatus::Converted);
    }

    /** Admins and moderators who can work on leads. */
    public static function team(): Builder
    {
        return User::query()->where('status', 'active')->where(fn (Builder $q) => $q->where('role', 'super_admin')
            ->orWhere(fn (Builder $m) => $m->where('role', 'moderator')->whereHas('permissions', fn (Builder $p) => $p->where('key', 'leads.manage'))))
            ->orderBy('name');
    }
}

<?php

namespace App\Policies;

use App\Enums\VenueStatus;
use App\Models\User;
use App\Models\Venue;

class VenuePolicy
{
    /** The public venue page: everyone for live venues; the owner and admins may preview any status. */
    public function view(?User $user, Venue $venue): bool
    {
        return $venue->isPubliclyVisible()
            || ($user !== null && ($venue->owner_id === $user->id || $user->hasPermission('venues.moderate')));
    }

    /** Owners can only edit their own venues (this also covers the venue's spaces and media). */
    public function update(User $user, Venue $venue): bool
    {
        return $user->isOwner() && $venue->owner_id === $user->id;
    }

    /** Only venues that were never public can be deleted. */
    public function delete(User $user, Venue $venue): bool
    {
        return $this->update($user, $venue)
            && in_array($venue->status, [VenueStatus::Draft, VenueStatus::Rejected], true);
    }
}

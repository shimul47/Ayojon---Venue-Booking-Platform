<?php

namespace App\Policies;

use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    /** The venue's owner can reply to a review and report it. */
    public function answer(User $user, Review $review): bool
    {
        return $user->isOwner() && $review->venue->owner_id === $user->id;
    }
}

<?php

namespace App\Policies;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    /** The customer who made it, the venue's owner, or an admin with bookings.view. */
    public function view(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            || $this->ownsVenue($user, $booking)
            || $user->hasPermission('bookings.view');
    }

    /** The customer pays the down payment after approval, before the deadline, and never twice. */
    public function pay(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            && $booking->status === BookingStatus::Approved
            && $booking->pay_by->isFuture()
            && $booking->payments()->inReview()->doesntExist();
    }

    /** The customer can cancel before paying. */
    public function cancel(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            && in_array($booking->status, [BookingStatus::Pending, BookingStatus::Approved], true)
            && $booking->payments()->inReview()->doesntExist();
    }

    /** The customer can still cancel after paying, until the event starts. The refund policy decides what they get back. */
    public function cancelPaid(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            && $booking->status === BookingStatus::Confirmed
            && $booking->startsAt()->isFuture();
    }

    /** The customer reviews the venue once, after the event. */
    public function review(User $user, Booking $booking): bool
    {
        return $booking->user_id === $user->id
            && $booking->status === BookingStatus::Completed
            && $booking->review()->doesntExist();
    }

    /** The owner approves or rejects a new request. */
    public function respond(User $user, Booking $booking): bool
    {
        return $this->ownsVenue($user, $booking) && $booking->status === BookingStatus::Pending;
    }

    public function markBalancePaid(User $user, Booking $booking): bool
    {
        return $this->ownsVenue($user, $booking)
            && in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)
            && $booking->balance_status === 'unpaid';
    }

    private function ownsVenue(User $user, Booking $booking): bool
    {
        return $user->isOwner() && $booking->venue?->owner_id === $user->id;
    }
}

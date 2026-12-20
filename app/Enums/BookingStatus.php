<?php

namespace App\Enums;

/**
 * pending → approved → confirmed → completed
 *    ↘ rejected   ↘ expired (no answer / no payment)   ↘ cancelled
 */
enum BookingStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for owner',
            self::Approved => 'Approved – pay to confirm',
            self::Confirmed => 'Confirmed',
            self::Completed => 'Completed',
            self::Rejected => 'Rejected',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
        };
    }

    /** Shorter label for the owner's lists. */
    public function ownerLabel(): string
    {
        return match ($this) {
            self::Pending => 'New request',
            self::Approved => 'Waiting for payment',
            default => $this->label(),
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Confirmed => 'success',
            self::Completed => 'accent',
            self::Rejected, self::Cancelled => 'danger',
            self::Expired => 'muted',
        };
    }

    /** These statuses hold the space (their occupancy rows stay). */
    public function holdsSpace(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::Confirmed, self::Completed], true);
    }

    /** @return self[] */
    public static function open(): array
    {
        return [self::Pending, self::Approved, self::Confirmed];
    }

    /** @return self[] */
    public static function closed(): array
    {
        return [self::Rejected, self::Expired, self::Cancelled];
    }
}

<?php

namespace App\Enums;

enum VenueStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Waiting for approval',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Suspended => 'Suspended',
        };
    }

    /** Badge style used by <x-badge>. */
    public function badge(): string
    {
        return match ($this) {
            self::Approved => 'solid',
            self::Pending => 'dashed',
            self::Rejected, self::Suspended => 'muted',
            self::Draft => 'outline',
        };
    }
}

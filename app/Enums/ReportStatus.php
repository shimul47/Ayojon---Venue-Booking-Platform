<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Open = 'open';       // waiting for an admin
    case Kept = 'kept';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Reported, waiting for an admin',
            self::Kept => 'Reported, an admin kept it',
            self::Removed => 'Reported, an admin removed it',
        };
    }
}

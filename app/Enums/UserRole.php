<?php

namespace App\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Owner = 'owner';
    case Moderator = 'moderator';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Customer',
            self::Owner => 'Venue owner',
            self::Moderator => 'Moderator',
            self::SuperAdmin => 'Super admin',
        };
    }

    public function isAdmin(): bool
    {
        return $this === self::Moderator || $this === self::SuperAdmin;
    }
}

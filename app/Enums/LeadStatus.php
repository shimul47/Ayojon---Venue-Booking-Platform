<?php

namespace App\Enums;

/** new → contacted → negotiating → converted or lost */
enum LeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Negotiating = 'negotiating';
    case Converted = 'converted';
    case Lost = 'lost';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function badge(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Contacted, self::Negotiating => 'warning',
            self::Converted => 'success',
            self::Lost => 'muted',
        };
    }

    /** @return self[] still worth working on */
    public static function open(): array
    {
        return [self::New, self::Contacted, self::Negotiating];
    }

    /** @return array<string, string> for a select */
    public static function options(): array
    {
        return array_combine(array_column(self::cases(), 'value'), array_map(fn (self $s) => $s->label(), self::cases()));
    }
}

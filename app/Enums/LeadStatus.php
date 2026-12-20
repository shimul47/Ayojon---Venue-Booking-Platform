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
            self::New => 'dashed',
            self::Contacted, self::Negotiating => 'muted',
            self::Converted => 'solid',
            self::Lost => 'outline',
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

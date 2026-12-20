<?php

namespace App\Enums;

/** Ways to move money outside Stripe. */
enum TransferMethod: string
{
    case Bank = 'bank';
    case Bkash = 'bkash';
    case Nagad = 'nagad';

    public function label(): string
    {
        return match ($this) {
            self::Bank => 'Bank transfer',
            self::Bkash => 'bKash',
            self::Nagad => 'Nagad',
        };
    }

    /** @return array<string, string> for a select */
    public static function options(): array
    {
        return array_column(array_map(fn (self $m) => ['value' => $m->value, 'label' => $m->label()], self::cases()), 'label', 'value');
    }
}

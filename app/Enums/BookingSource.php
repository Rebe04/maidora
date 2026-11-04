<?php

namespace App\Enums;

/** Where a booking came from. */
enum BookingSource: string implements HasLabel
{
    case Online = 'online';
    case Admin = 'admin';
    case Quote = 'quote';
    case Series = 'series';

    public function label(): string
    {
        return match ($this) {
            self::Online => 'Website',
            self::Admin => 'Added by the team',
            self::Quote => 'From a quote request',
            self::Series => 'Regular clean',
        };
    }
}

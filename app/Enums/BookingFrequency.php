<?php

namespace App\Enums;

/** How often a clean repeats. The values match the quote form's frequencies, plus every 4 weeks. */
enum BookingFrequency: string implements HasLabel
{
    case Once = 'once';
    case Weekly = 'weekly';
    case Fortnightly = 'fortnightly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'One-off',
            self::Weekly => 'Weekly',
            self::Fortnightly => 'Fortnightly',
            self::Monthly => 'Every 4 weeks',
        };
    }

    /** Weeks between visits; null for a one-off clean. */
    public function intervalWeeks(): ?int
    {
        return match ($this) {
            self::Once => null,
            self::Weekly => 1,
            self::Fortnightly => 2,
            self::Monthly => 4,
        };
    }

    public function repeats(): bool
    {
        return $this !== self::Once;
    }
}

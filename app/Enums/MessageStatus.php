<?php

namespace App\Enums;

/** Where a Contact page message is in the inbox. */
enum MessageStatus: string implements HasLabel
{
    case New = 'new';
    case Replied = 'replied';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Replied => 'Replied',
            self::Archived => 'Archived',
        };
    }
}

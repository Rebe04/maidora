<?php

namespace App\Enums;

/** Where a job application is in the hiring process. */
enum ApplicationStatus: string implements HasLabel
{
    case New = 'new';
    case Reviewing = 'reviewing';
    case Interview = 'interview';
    case Hired = 'hired';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Reviewing => 'In review',
            self::Interview => 'Interview',
            self::Hired => 'Hired',
            self::Declined => 'Declined',
        };
    }
}

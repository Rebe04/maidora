<?php

namespace App\Enums;

enum UserRole: string
{
    /** Full access, including users and business settings. */
    case Owner = 'owner';

    /** Content and inboxes, without users or settings. */
    case Editor = 'editor';

    /** No admin: only their teams' jobs ("My jobs" at /crew). */
    case Cleaner = 'cleaner';

    /**
     * Roles that use the admin.
     *
     * @return list<self>
     */
    public static function staff(): array
    {
        return [self::Owner, self::Editor];
    }
}

<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Confirmation emails go to whatever address a visitor types, so one address gets
 * only a few a day: the forms can't be used to flood someone else's inbox.
 */
class ConfirmationLimiter
{
    private const PER_ADDRESS = 3;

    private const WINDOW_SECONDS = 86_400;

    public static function allows(string $email): bool
    {
        return RateLimiter::attempt('form-confirmation:'.sha1(mb_strtolower(trim($email))), self::PER_ADDRESS, fn () => true, self::WINDOW_SECONDS);
    }
}

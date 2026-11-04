<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cleaners' jobs app accounts: created by the owner, then opened with a welcome
 * link. The link works for a week (it can go by email or WhatsApp) and only
 * until the cleaner chooses a password: it carries a fingerprint of the current one.
 */
class CleanerAccounts
{
    public const WELCOME_DAYS = 7;

    /**
     * The cleaner account for an email: theirs if they already have one (on another team),
     * or a new one, still to be invited (`wasRecentlyCreated`).
     *
     * @throws ValidationException when the email belongs to someone who uses the admin
     */
    public static function findOrCreate(string $name, string $email): User
    {
        $email = mb_strtolower(trim($email));
        $user = User::query()->where('email', $email)->first();

        // A staff account isn't turned into a cleaner (and can't be added as one).
        if ($user !== null && ! $user->isCleaner()) {
            throw ValidationException::withMessages(['email' => 'That email belongs to someone who uses the admin. Use another email for their jobs app.']);
        }

        return $user ?? User::query()->forceCreate([
            'name' => trim($name),
            'email' => $email,
            // They choose their own from the invitation; nobody knows this one.
            'password' => Str::password(40),
            'role' => UserRole::Cleaner,
            // The owner added this address; the invitation link proves it works.
            'email_verified_at' => now(),
        ]);
    }

    /** A week-long link to choose their password (and get into "My jobs"). */
    public static function welcomeUrl(User $user): string
    {
        return URL::temporarySignedRoute('crew.welcome', now()->addDays(self::WELCOME_DAYS), ['user' => $user->id, 'check' => self::fingerprint($user)]);
    }

    /** Changes with their password, so a link stops working once they've chosen one. */
    public static function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', $user->getAuthPassword(), (string) config('app.key')), 0, 16);
    }
}

<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;

/** A cleaner's account is active from the first time they choose their password or sign in ("Invited" until then). */
class MarkCleanerActive
{
    public function handle(PasswordReset|Login $event): void
    {
        $user = $event->user;

        if ($user instanceof User && $user->isCleaner() && $user->activated_at === null) {
            $user->forceFill(['activated_at' => now()])->save();
        }
    }
}

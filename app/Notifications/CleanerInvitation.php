<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\CleanerAccounts;
use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new cleaner's way in: a week-long link to choose their password, then "My jobs" on their phone. */
class CleanerInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $business = Settings::business()['name'];

        return (new MailMessage)
            ->subject("Your {$business} jobs app")
            ->greeting('Welcome to the team')
            ->line("{$business} has set you up on its jobs app. Your jobs, addresses and checklists are in one place, ready on your phone.")
            ->action('Choose your password', CleanerAccounts::welcomeUrl($notifiable))
            ->line('The link works for '.CleanerAccounts::WELCOME_DAYS.' days, until you’ve chosen your password. If it has run out, ask the office for a new one.')
            ->line('After that, sign in at '.url('/login').' to see your jobs.');
    }
}

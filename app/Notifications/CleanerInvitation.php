<?php

namespace App\Notifications;

use App\Support\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new cleaner's way in: a link to choose their password, then "My jobs" on their phone. */
class CleanerInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = Settings::business()['name'];
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);

        return (new MailMessage)
            ->subject("Your {$business} jobs app")
            ->greeting('Welcome to the team')
            ->line("{$business} has added you to a cleaning team. Your jobs, addresses and checklists are in one place, ready on your phone.")
            ->action('Choose your password', $url)
            ->line('The link works for '.config('auth.passwords.users.expire', 60).' minutes. If it has run out, use “Forgot password” on the sign-in page.')
            ->line('After that, sign in at '.url('/login').' to see your jobs.');
    }
}

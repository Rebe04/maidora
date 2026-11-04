<?php

namespace App\Console\Commands;

use App\Bookings\BookingMailer;
use App\Enums\BookingStatus;
use App\Mail\Bookings\BookingReminder;
use App\Models\Booking;
use App\Support\Settings;
use Illuminate\Console\Command;
use Throwable;

/** Emails each confirmed booking's customer `reminder_hours` before it, once (a move resets it). */
class SendBookingReminders extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Email reminders for confirmed bookings coming up soon';

    public function handle(): int
    {
        $hours = Settings::bookings()['reminder_hours'];
        if ($hours === 0) {
            $this->info('Reminders are switched off.');

            return self::SUCCESS;
        }

        $sent = 0;
        Booking::query()
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at')
            ->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addHours($hours))
            ->orderBy('starts_at')
            ->each(function (Booking $booking) use (&$sent) {
                // Claimed first: two runs at once never send it twice.
                $claimed = Booking::query()->whereKey($booking->id)->whereNull('reminder_sent_at')->update(['reminder_sent_at' => now()]);
                if ($claimed !== 1) {
                    return;
                }
                try {
                    if (BookingMailer::toCustomer($booking, new BookingReminder($booking))) {
                        $sent++;
                    }
                } catch (Throwable $exception) {
                    // Not queued: released, so the next hourly run tries again.
                    Booking::query()->whereKey($booking->id)->update(['reminder_sent_at' => null]);
                    report($exception);
                }
            });

        $this->info("Sent {$sent} ".($sent === 1 ? 'reminder' : 'reminders').'.');

        return self::SUCCESS;
    }
}

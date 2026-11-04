<?php

namespace App\Bookings;

use App\Models\Booking;
use App\Support\ConfirmationLimiter;
use App\Support\Settings;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/** Who booking emails go to, and when they don't go at all. */
final class BookingMailer
{
    /**
     * To the booking's customer, unless they were anonymised. `$limited` caps emails to an
     * address typed by a visitor, so the booking form can't flood someone else's inbox.
     */
    public static function toCustomer(Booking $booking, Mailable $mail, bool $limited = false): bool
    {
        $customer = $booking->customer;
        if ($customer === null || $customer->email === '' || str_ends_with($customer->email, '@anonymised.invalid')) {
            return false;
        }
        if ($limited && ! ConfirmationLimiter::allows($customer->email)) {
            return false;
        }

        Mail::to($customer->email, $customer->name)->queue($mail);

        return true;
    }

    /** To the people who look after bookings (the business's notification address while that list is empty). */
    public static function toTeam(Mailable $mail): bool
    {
        $recipients = Settings::bookingRecipients();
        if ($recipients === []) {
            return false;
        }

        Mail::to($recipients)->queue($mail);

        return true;
    }
}

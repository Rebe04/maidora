<?php

namespace App\Bookings;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Support\Settings;

/**
 * A calendar file (RFC 5545) for the customer's booking emails: add it to the calendar,
 * and a later one with the same UID moves or cancels it there.
 */
final class Ics
{
    /** The calendar file for the booking as it is now: an invite, or a cancellation once it no longer holds its time. */
    public static function for(Booking $booking): string
    {
        $cancelled = self::isCancellation($booking);
        $business = Settings::business();
        $organizer = $business['email'] ?: config('mail.from.address');
        $summary = "{$business['name']}: {$booking->service_title}";
        $description = "Arriving {$booking->arrivalLabel()}. Booking {$booking->reference}.";
        if ($url = $booking->manageUrl()) {
            $description .= " Manage your booking: {$url}";
        }

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Maidora//Bookings//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:'.($cancelled ? 'CANCEL' : 'REQUEST'),
            'BEGIN:VEVENT',
            'UID:'.self::uid($booking),
            'DTSTAMP:'.self::utc(now()),
            'SEQUENCE:'.self::sequence($booking),
            // From the start of the arrival window the customer was given, not the team's planned start.
            'DTSTART:'.self::utc(self::arrivalStart($booking)),
            'DTEND:'.self::utc($booking->ends_at),
            'SUMMARY:'.self::text($summary),
            'LOCATION:'.self::text($booking->address->oneLine()),
            'DESCRIPTION:'.self::text($description),
            'ORGANIZER;CN='.self::param($business['name']).':mailto:'.$organizer,
            // Required for REQUEST and CANCEL (RFC 5546); the customer has already said yes by booking.
            'ATTENDEE;CN='.self::param($booking->customer->name).';PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:'.$booking->customer->email,
            'STATUS:'.($cancelled ? 'CANCELLED' : 'CONFIRMED'),
            'TRANSP:OPAQUE',
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** Whether the file takes the event off the calendar (cancelled, declined, a no-show). */
    public static function isCancellation(Booking $booking): bool
    {
        return ! $booking->status->holdsSlot() && $booking->status !== BookingStatus::Completed;
    }

    /** The start of the booking's arrival window that day, or its own start for an exact time. */
    private static function arrivalStart(Booking $booking): \DateTimeInterface
    {
        $window = collect(Settings::bookings()['windows'])->firstWhere('key', $booking->window_key);
        if ($window === null) {
            return $booking->starts_at;
        }
        $start = $booking->starts_at->setTimeFromTimeString($window['start']);

        return $start->lte($booking->starts_at) ? $start : $booking->starts_at;
    }

    /** The same for every version of the booking, so calendars update the event instead of adding another. */
    public static function uid(Booking $booking): string
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'maidora.com.au';

        return "{$booking->reference}@{$host}";
    }

    /** Goes up with each move, and once more when cancelled, so the newest file wins. */
    public static function sequence(Booking $booking): int
    {
        $moves = $booking->events()->where('type', 'rescheduled')->count();

        return $moves + ($booking->status === BookingStatus::Cancelled || $booking->status === BookingStatus::Declined ? 1 : 0);
    }

    private static function utc(\DateTimeInterface $time): string
    {
        return (new \DateTimeImmutable('@'.$time->getTimestamp()))->format('Ymd\THis\Z');
    }

    /** TEXT values: backslash, semicolon, comma and line breaks are escaped. */
    private static function text(string $value): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $value);
    }

    /** A parameter value (the organiser's name), quoted; quotes aren't allowed inside. */
    private static function param(string $value): string
    {
        return '"'.str_replace(['"', "\r", "\n"], ["'", ' ', ' '], $value).'"';
    }

    /** Lines longer than 75 bytes continue on the next line after a space, never splitting a character. */
    private static function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > ($out === '' ? 75 : 74)) {
                $out .= ($out === '' ? '' : "\r\n ").$current;
                $current = '';
            }
            $current .= $char;
        }

        return $out === '' ? $current : "{$out}\r\n {$current}";
    }
}

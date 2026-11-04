<?php

namespace App\Listeners\Bookings;

use App\Bookings\SeriesGenerator;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingCreated;
use App\Events\Bookings\BookingStatusChanged;
use LogicException;
use Throwable;

/**
 * A regular clean booked on the website becomes a series once it's confirmed (straight away
 * with auto-confirm, or when the team confirms the request), so its next visits are planned.
 */
class StartSeriesWhenConfirmed
{
    public function handle(BookingCreated|BookingStatusChanged $event): void
    {
        $booking = $event->booking->fresh();
        if ($booking === null
            || $booking->source !== BookingSource::Online
            || $booking->status !== BookingStatus::Confirmed
            || $booking->series_id !== null
            || ! $booking->frequency->repeats()
            // Moved past while waiting: nothing to plan from.
            || $booking->starts_at->isPast()) {
            return;
        }

        try {
            SeriesGenerator::make()->startFrom($booking, $booking->frequency);
        } catch (LogicException) {
            // Started already (the same confirmation handled twice): nothing to do.
        } catch (Throwable $exception) {
            // The booking itself is made: a hiccup planning the next visits is flagged, not shown to the visitor.
            report($exception);
            $booking->refresh()->update(['needs_attention' => true, 'attention_reason' => $booking->series_id === null
                ? 'Booked as a regular clean, but it couldn’t be set up. Make it regular from this booking.'
                : 'Booked as a regular clean, but not all its next visits could be planned. Pause and resume the regular clean to plan them.']);
        }
    }
}

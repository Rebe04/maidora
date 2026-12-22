<?php

namespace App\Http\Controllers\Admin;

use App\Bookings\BookingDraft;
use App\Bookings\BookingPlacer;
use App\Bookings\BookingQuote;
use App\Bookings\SlotConflict;
use App\Bookings\SlotTaken;
use App\Enums\BookingFrequency;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingCreated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MoveBookingRequest;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;

/**
 * A weekly clean the customer wants more than once a week: each extra day is a booking of
 * its own, the same clean on another day (2026-12-21). It's added as pending, without the
 * booking fee (paid once); confirming it starts its own weekly visits, like the first one.
 */
class AnotherWeeklyDayController extends Controller
{
    public function __invoke(MoveBookingRequest $request, Booking $booking): RedirectResponse
    {
        if ($booking->frequency !== BookingFrequency::Weekly || $booking->visits_per_week < 2 || ! $booking->status->holdsSlot()) {
            return back()->with('error', 'Only a weekly clean the customer wants more than once a week can have another day.');
        }

        $data = $request->validated();
        $booking->loadMissing(['customer', 'address', 'service']);
        $userId = $request->user()->id;

        $draft = new BookingDraft(
            customer: $booking->customer,
            address: $booking->address,
            service: $booking->service,
            serviceTitle: $booking->service_title,
            bedrooms: $booking->bedrooms,
            bathrooms: $booking->bathrooms,
            frequency: BookingFrequency::Weekly,
            quote: new BookingQuote(
                $booking->price_estimate === null ? null : $booking->price_estimate - $booking->booking_fee,
                $booking->duration_minutes,
                $booking->extras ?? [],
            ),
            date: CarbonImmutable::parse($data['date']),
            windowKey: $data['window_key'] ?? 'custom',
            status: BookingStatus::Pending,
            // Like the first day: once confirmed, its weekly visits are planned.
            source: $booking->source,
            customerNotes: $booking->customer_notes,
            userId: $userId,
        );

        try {
            $copy = $data['mode'] === 'window'
                ? BookingPlacer::forTeam()->place($draft)
                : BookingPlacer::forTeam()->placeAt($draft, $data['crew_id'] ?? null, CarbonImmutable::parse("{$data['date']} {$data['start_time']}"), (bool) ($data['override'] ?? false));
        } catch (SlotTaken) {
            return back()->withErrors(['window_key' => 'Nobody is free in that window on that day. Choose another window, or set an exact time.']);
        } catch (SlotConflict $conflict) {
            return back()->withErrors(['conflicts' => implode("\n", $conflict->reasons)]);
        }

        $copy->record('day_of', ['reference' => $booking->reference, 'id' => $booking->id], $userId);
        $booking->record('day_added', ['reference' => $copy->reference, 'id' => $copy->id], $userId);
        // Pending: the customer hears about it when it's confirmed.
        BookingCreated::dispatch($copy, 'team', false);

        return back()->with('success', "{$copy->reference} added for another day of the week. Confirm it to plan its weekly visits.");
    }
}

<?php

namespace App\Http\Controllers;

use App\Bookings\Availability;
use App\Bookings\BookingPlacer;
use App\Bookings\BookingTransitions;
use App\Bookings\SlotTaken;
use App\Content\PublicPages;
use App\Enums\BookingStatus;
use App\Events\Bookings\BookingRescheduled;
use App\Models\Booking;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * The customer's own page for a booking, opened from the signed link in their emails:
 * see it, move it or cancel it (skip it, for a regular clean's visit) until the cut-off.
 * A website request the office hasn't confirmed can't be moved here (the office calls
 * to agree the time), only withdrawn.
 */
class ManageBookingController extends Controller
{
    public function show(string $reference, PublicPages $public): Response
    {
        $booking = $this->booking($reference);
        $expires = $booking->manageExpiry();
        $sign = fn (string $route) => URL::temporarySignedRoute($route, $expires, ['reference' => $booking->reference]);

        return Inertia::render('booking-manage', [
            ...$public->site(),
            'booking' => [
                'reference' => $booking->reference,
                'status' => $booking->status->value,
                'statusLabel' => $booking->status->label(),
                'service' => $booking->service_title,
                'home' => $booking->homeLabel(),
                'extras' => array_column($booking->extras ?? [], 'name'),
                'frequency' => $booking->frequency->label(),
                'date' => $booking->starts_at->toDateString(),
                'arrival' => $booking->arrivalLabel(),
                'address' => $booking->address->oneLine(),
                'price' => $booking->price_final ?? $booking->price_estimate,
                'regular' => $booking->series_id !== null,
                // A website request not arranged yet: what they asked for, instead of a day nobody agreed.
                'preferences' => $booking->hasPlaceholderTime()
                    ? collect($booking->preferenceRows())->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])->values()->all()
                    : null,
                // A request the office hasn't confirmed: they call to agree any change.
                'request' => $booking->isRequest(),
            ],
            'canMove' => $this->canChange($booking) && ! $booking->isRequest(),
            'canCancel' => $this->canCancel($booking),
            'cutoffHours' => Settings::bookings()['cancel_cutoff_hours'],
            'windows' => array_map(fn (array $window) => ['key' => $window['key'], 'label' => $window['label']], Settings::bookings()['windows']),
            'urls' => [
                'availability' => $sign('bookings.manage.availability'),
                'reschedule' => $sign('bookings.manage.reschedule'),
                'cancel' => $sign('bookings.manage.cancel'),
            ],
        ])->withViewData(['meta' => [
            'title' => "Your booking {$booking->reference} | Maidora",
            'description' => 'See, move or cancel your Maidora booking.',
            // A private page: kept out of search results and link previews.
            'noindex' => true,
        ]]);
    }

    /** Free days and arrival windows for moving this booking (its own time counts as free). */
    public function availability(Request $request, string $reference): JsonResponse
    {
        // The month changes as the customer browses, so it's left out of the signature.
        abort_unless($request->hasValidSignatureWhileIgnoring(['month']), 403);
        $booking = $this->booking($reference);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $availability = Availability::make();
        $first = $availability->earliestStart()->startOfDay();
        $last = $availability->lastDate();
        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month']);

        return response()->json([
            'first' => $first->toDateString(),
            'last' => $last->toDateString(),
            'days' => collect($availability->days($month->max($first), $month->endOfMonth()->min($last), $booking->duration_minutes, $booking->id))
                ->map(fn (array $windows) => array_keys(array_filter($windows)))
                ->all(),
        ]);
    }

    public function reschedule(Request $request, string $reference): RedirectResponse
    {
        $booking = $this->booking($reference);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'window_key' => ['required', 'string', Rule::in(array_column(Settings::bookings()['windows'], 'key'))],
        ], ['window_key.in' => 'Choose an arrival time.']);

        if ($booking->isRequest()) {
            return back()->withErrors(['form' => $this->callUs('We’ll call you to agree the day and time. If something has changed, please ')]);
        }
        if (! $this->canChange($booking)) {
            return back()->withErrors(['form' => $this->tooLate()]);
        }

        $from = $booking->starts_at;
        try {
            $booking = BookingPlacer::make()->reschedule($booking, CarbonImmutable::parse($data['date']), $data['window_key'], 'customer');
        } catch (SlotTaken) {
            return back()->withErrors(['window_key' => 'Sorry, that time has just been taken. Please choose another.']);
        } catch (LogicException) {
            return back()->withErrors(['form' => $this->tooLate()]);
        }

        if (! $booking->starts_at->eq($from)) {
            BookingRescheduled::dispatch($booking, $from, 'customer', true);
        }

        return back()->with('success', 'Your booking has a new time. We’ve emailed you the details.');
    }

    /** Cancels the booking, or skips this one visit of a regular clean (the next ones stay). */
    public function cancel(Request $request, string $reference): RedirectResponse
    {
        $booking = $this->booking($reference);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        // Sent twice (a double tap): it's already done.
        if ($booking->status === BookingStatus::Cancelled && $booking->cancelled_by === 'customer') {
            return back()->with('success', $booking->series_id !== null ? 'This visit is skipped.' : 'Your booking is cancelled.');
        }
        if (! $this->canCancel($booking)) {
            return back()->withErrors(['form' => $this->tooLate()]);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($booking->series_id !== null) {
            $reason = $reason === '' ? 'Skipped this visit' : "Skipped this visit: {$reason}";
        }

        try {
            BookingTransitions::apply($booking, BookingStatus::Cancelled, $reason, 'customer');
        } catch (LogicException) {
            return back()->withErrors(['form' => $this->tooLate()]);
        }

        return back()->with('success', $booking->series_id !== null
            ? 'This visit is skipped. Your next visits stay as they are.'
            : 'Your booking is cancelled. We’ve emailed you a confirmation.');
    }

    private function booking(string $reference): Booking
    {
        return Booking::query()->with('address')->where('reference', $reference)->firstOrFail();
    }

    /** Still holding its time, and the cut-off hasn't passed. */
    private function canChange(Booking $booking): bool
    {
        return $booking->status->holdsSlot()
            && $booking->starts_at->subHours(Settings::bookings()['cancel_cutoff_hours'])->isFuture();
    }

    /** A request whose time nobody agreed yet can be withdrawn any time; anything else until the cut-off. */
    private function canCancel(Booking $booking): bool
    {
        return $booking->hasPlaceholderTime() ? $booking->status->holdsSlot() : $this->canChange($booking);
    }

    private function tooLate(): string
    {
        return $this->callUs('This booking can’t be changed online any more. Please ');
    }

    /** `$lead` ends where "call us on …" goes. */
    private function callUs(string $lead): string
    {
        $phone = Settings::publicContact()['phone'] ?? null;

        return $lead.($phone ? "call us on {$phone}" : 'contact us').'.';
    }
}

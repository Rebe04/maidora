<?php

namespace App\Http\Controllers\Admin;

use App\Bookings\SeriesGenerator;
use App\Enums\BookingFrequency;
use App\Enums\BookingStatus;
use App\Enums\SeriesStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingSeries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;

/** Regular cleans: starting one from a booking, pausing, resuming, ending, and "this and future visits" changes. */
class SeriesController extends Controller
{
    public function store(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'frequency' => ['required', Rule::in(['weekly', 'fortnightly', 'monthly'])],
        ]);

        // Read again, locked: a double click must not set up two regular cleans.
        $booking = DB::transaction(fn () => Booking::query()->lockForUpdate()->findOrFail($booking->id));
        if ($booking->series_id !== null) {
            return back()->with('error', 'This booking is already part of a regular clean.');
        }
        // Its visits are created confirmed, so the first one must be too.
        if ($booking->status !== BookingStatus::Confirmed) {
            return back()->with('error', 'Confirm the booking first: a regular clean starts from a confirmed booking.');
        }

        try {
            $series = SeriesGenerator::make()->startFrom($booking, BookingFrequency::from($data['frequency']), $request->user()->id);
        } catch (LogicException) {
            return back()->with('error', 'This booking is already part of a regular clean.');
        }
        $planned = $series->bookings()->count() - 1;

        return back()->with('success', "Regular clean set up: {$planned} more ".($planned === 1 ? 'visit' : 'visits').' planned.');
    }

    public function status(Request $request, BookingSeries $series): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['pause', 'resume', 'end'])]]);

        $ended = $series->status === SeriesStatus::Ended;
        if ($ended && $data['action'] !== 'resume') {
            return back()->with('error', 'This regular clean has ended. Restart it to plan its visits again.');
        }

        $generator = SeriesGenerator::make();

        if ($data['action'] === 'pause') {
            $generator->pause($series);

            return back()->with('success', 'Regular clean paused. Visits already planned stay as they are.');
        }

        if ($data['action'] === 'resume') {
            $planned = $generator->resume($series, $request->user()->id);

            return back()->with('success', 'Regular clean '.($ended ? 'restarted' : 'resumed').": {$planned} new ".($planned === 1 ? 'visit' : 'visits').' planned.');
        }

        $cancelled = $generator->end($series, $request->user()->id);

        return back()->with('success', "Regular clean ended. {$cancelled} upcoming ".($cancelled === 1 ? 'visit' : 'visits').' cancelled.');
    }

    /** "This and future visits": from the given visit on. */
    public function update(Request $request, BookingSeries $series): RedirectResponse
    {
        $data = $request->validate([
            'from' => ['required', 'integer', Rule::exists('bookings', 'id')->where('series_id', $series->id)],
            'crew_id' => ['nullable', 'integer', 'exists:crews,id'],
            'start_time' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/'],
            // Dollars in the form.
            'price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100000'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:720', 'multiple_of:15'],
        ], [
            'start_time.regex' => 'Use a time on the quarter hour, like 09:00 or 09:30.',
        ]);

        if ($series->status === SeriesStatus::Ended) {
            return back()->with('error', 'This regular clean has ended.');
        }

        $timeChanged = "{$data['start_time']}:00" !== $series->start_time;
        $flagged = SeriesGenerator::make()->changeFrom($series, Booking::query()->findOrFail($data['from']), [
            'crew_id' => $data['crew_id'] ?? null,
            'start_time' => "{$data['start_time']}:00",
            // An emptied price clears it; a form without the field keeps the current one.
            'price' => array_key_exists('price', $data)
                ? ($data['price'] === null ? null : (int) round((float) $data['price'] * 100))
                : $series->price,
            'duration_minutes' => (int) $data['duration_minutes'],
        ], $request->user()->id);

        $message = $flagged > 0
            ? "Regular clean updated. {$flagged} ".($flagged === 1 ? 'visit clashes' : 'visits clash').' and '.($flagged === 1 ? 'is' : 'are').' marked “Needs attention”.'
            : 'Regular clean updated from this visit on.';
        // No email goes out for each visit: the team tells the customer once.
        if ($timeChanged) {
            $message .= ' Let the customer know about the new time.';
        }

        return back()->with('success', $message);
    }
}

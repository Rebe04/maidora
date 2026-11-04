<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TimeOffRequest;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\TimeOff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Leave and closures. Bookings already inside new time off are flagged for the owner, never moved silently. */
class TimeOffController extends Controller
{
    public function store(TimeOffRequest $request): RedirectResponse
    {
        $flagged = DB::transaction(function () use ($request) {
            $off = TimeOff::query()->create([
                'crew_id' => $request->validated('crew_id'),
                'starts_at' => $request->startsAt(),
                'ends_at' => $request->endsAt(),
                'reason' => $request->validated('reason'),
            ]);

            $who = $off->crew_id === null ? 'The business is closed' : Crew::query()->whereKey($off->crew_id)->value('name').' is off';
            $reason = mb_substr($who.($off->reason ? ": {$off->reason}" : '').'.', 0, 200);

            $inside = Booking::query()->holdingSlot()->overlapping($off->starts_at, $off->ends_at)
                ->when($off->crew_id !== null, fn ($query) => $query->where('crew_id', $off->crew_id));
            $count = (clone $inside)->count();
            // Bookings already flagged keep their first reason.
            $inside->where('needs_attention', false)->update(['needs_attention' => true, 'attention_reason' => $reason]);

            return $count;
        });

        return back()->with('success', $flagged > 0
            ? "Time off added. {$flagged} ".($flagged === 1 ? 'booking falls' : 'bookings fall').' inside it and '.($flagged === 1 ? 'is' : 'are').' marked “Needs attention”.'
            : 'Time off added.');
    }

    public function destroy(TimeOff $timeOff): RedirectResponse
    {
        Gate::authorize('manage-settings');

        $timeOff->delete();

        return back()->with('success', 'Time off removed.');
    }
}

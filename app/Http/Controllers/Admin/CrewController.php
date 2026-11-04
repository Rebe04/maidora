<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CrewRequest;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\CrewHour;
use App\Models\TimeOff;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Teams, their weekly hours and time off (owner only): what online booking offers depends on them. */
class CrewController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-settings');

        $upcoming = Booking::query()->holdingSlot()->where('starts_at', '>=', now())->whereNotNull('crew_id')
            ->selectRaw('crew_id, count(*) as total')->groupBy('crew_id')->pluck('total', 'crew_id');

        return Inertia::render('admin/crews/index', [
            'crews' => Crew::query()->ordered()->with(['hours', 'cleaners:users.id,users.name,users.email'])->get()->map(fn (Crew $crew) => [
                'id' => $crew->id,
                'name' => $crew->name,
                'color' => $crew->color,
                'members' => $crew->members,
                'is_active' => $crew->is_active,
                'hours' => $crew->hours->map(fn (CrewHour $hour) => [
                    'weekday' => $hour->weekday,
                    'start' => substr($hour->starts_at, 0, 5),
                    'end' => substr($hour->ends_at, 0, 5),
                ])->values(),
                'upcoming' => (int) ($upcoming[$crew->id] ?? 0),
                'cleaners' => $crew->cleaners->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->values(),
            ]),
            // Current and future time off, soonest first.
            'timeOff' => TimeOff::query()->with('crew:id,name,color')->where('ends_at', '>', now())->orderBy('starts_at')->get()
                ->map(fn (TimeOff $off) => [
                    'id' => $off->id,
                    'crew' => $off->crew ? ['id' => $off->crew->id, 'name' => $off->crew->name, 'color' => $off->crew->color] : null,
                    'startsAt' => $off->starts_at->toIso8601String(),
                    'endsAt' => $off->ends_at->toIso8601String(),
                    'reason' => $off->reason,
                ]),
            'colors' => Crew::COLORS,
        ]);
    }

    public function store(CrewRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request) {
            $crew = Crew::query()->create([...$request->crewData(), 'sort_order' => (Crew::query()->max('sort_order') ?? -1) + 1]);
            $crew->hours()->createMany($request->hours());
        });

        return back()->with('success', 'Team added.');
    }

    public function update(CrewRequest $request, Crew $crew): RedirectResponse
    {
        DB::transaction(function () use ($request, $crew) {
            $crew->update($request->crewData());
            $crew->hours()->delete();
            $crew->hours()->createMany($request->hours());
        });

        return back()->with('success', 'Team saved.');
    }

    public function destroy(Crew $crew): RedirectResponse
    {
        Gate::authorize('manage-settings');

        // Their upcoming jobs would be left without a team: pausing keeps them.
        $upcoming = $crew->bookings()->holdingSlot()->where('starts_at', '>=', now())->count();
        if ($upcoming > 0) {
            return back()->with('error', "{$crew->name} has {$upcoming} upcoming ".($upcoming === 1 ? 'booking' : 'bookings').'. Move them to another team, or pause this team instead.');
        }

        // Cleaners on no other team lose their jobs app account with it.
        DB::transaction(function () use ($crew) {
            $orphans = $crew->cleaners()->whereDoesntHave('crews', fn ($query) => $query->whereKeyNot($crew->id))->get();
            $crew->delete();
            $orphans->each->delete();
        });

        return back()->with('success', 'Team deleted.');
    }
}

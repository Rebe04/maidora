<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CrewRequest;
use App\Models\Booking;
use App\Models\Crew;
use App\Models\CrewHour;
use App\Models\TimeOff;
use App\Models\User;
use App\Notifications\CleanerInvitation;
use App\Support\CleanerAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Cleaners (most work alone) and teams, their weekly hours and time off (owner only): what online booking offers depends on them. */
class CrewController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-settings');

        $upcoming = Booking::query()->holdingSlot()->where('starts_at', '>=', now())->whereNotNull('crew_id')
            ->selectRaw('crew_id, count(*) as total')->groupBy('crew_id')->pluck('total', 'crew_id');

        return Inertia::render('admin/crews/index', [
            'crews' => Crew::query()->ordered()->with(['hours', 'cleaners:users.id,users.name,users.email,users.activated_at'])->get()->map(fn (Crew $crew) => [
                'id' => $crew->id,
                'name' => $crew->name,
                'color' => $crew->color,
                'members' => $crew->members,
                'phone' => $crew->phone,
                'address' => $crew->address,
                'is_active' => $crew->is_active,
                'solo' => $crew->solo,
                'hours' => $crew->hours->map(fn (CrewHour $hour) => [
                    'weekday' => $hour->weekday,
                    'start' => substr($hour->starts_at, 0, 5),
                    'end' => substr($hour->ends_at, 0, 5),
                ])->values(),
                'upcoming' => (int) ($upcoming[$crew->id] ?? 0),
                'cleaners' => $crew->cleaners->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'active' => $user->activated_at !== null])->values(),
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
        [$crew, $invited] = DB::transaction(function () use ($request) {
            $crew = Crew::query()->create([...$request->crewData(), 'solo' => $request->solo(), 'sort_order' => (Crew::query()->max('sort_order') ?? -1) + 1]);
            $crew->hours()->createMany($request->hours());

            return [$crew, $this->giveAccess($crew, $request->email())];
        });

        return $this->saved($crew, $invited, 'added');
    }

    public function update(CrewRequest $request, Crew $crew): RedirectResponse
    {
        $invited = DB::transaction(function () use ($request, $crew) {
            $crew->update($request->crewData());
            $crew->hours()->delete();
            $crew->hours()->createMany($request->hours());

            if (! $crew->solo) {
                return null;
            }

            // A cleaner's account goes by their name; the email of an existing one stays as it is.
            $cleaner = $crew->cleaners()->first();
            $cleaner?->update(['name' => $crew->name]);

            return $cleaner === null ? $this->giveAccess($crew, $request->email()) : null;
        });

        return $this->saved($crew, $invited, 'saved');
    }

    /** A solo cleaner given an email gets their jobs app account (an existing cleaner's, or a new one to invite). */
    private function giveAccess(Crew $crew, ?string $email): ?User
    {
        if ($email === null) {
            return null;
        }

        $cleaner = CleanerAccounts::findOrCreate($crew->name, $email);
        $crew->cleaners()->attach($cleaner->id);

        return $cleaner->wasRecentlyCreated ? $cleaner : null;
    }

    /** Emails a new account its invitation (once everything is saved) and says what happened. */
    private function saved(Crew $crew, ?User $invited, string $done): RedirectResponse
    {
        if ($invited === null) {
            return back()->with('success', $crew->solo ? "{$crew->name} is {$done}." : "Team {$done}.");
        }

        $invited->notify(new CleanerInvitation);

        return back()->with('success', "{$crew->name} is {$done}. We’ve emailed them a link to choose their password; you can also copy it from their card.");
    }

    public function destroy(Crew $crew): RedirectResponse
    {
        Gate::authorize('manage-settings');

        // Their upcoming jobs would be left without a team: pausing keeps them.
        $upcoming = $crew->bookings()->holdingSlot()->where('starts_at', '>=', now())->count();
        if ($upcoming > 0) {
            $instead = $crew->solo ? "pause {$crew->name} instead" : 'pause this team instead';

            return back()->with('error', "{$crew->name} has {$upcoming} upcoming ".($upcoming === 1 ? 'booking' : 'bookings').". Move them to someone else, or {$instead}.");
        }

        // Cleaners on no other team lose their jobs app account with it.
        DB::transaction(function () use ($crew) {
            $orphans = $crew->cleaners()->whereDoesntHave('crews', fn ($query) => $query->whereKeyNot($crew->id))->get();
            $crew->delete();
            $orphans->each->delete();
        });

        return back()->with('success', $crew->solo ? "{$crew->name} is deleted." : 'Team deleted.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\User;
use App\Notifications\CleanerInvitation;
use App\Support\CleanerAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The owner adds cleaners to a team (inviting the new ones), sends their links and takes them off it. */
class CrewCleanerController extends Controller
{
    public function store(Request $request, Crew $crew): RedirectResponse
    {
        // A cleaner who works alone gets their account from their own form.
        abort_if($crew->solo, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $user = CleanerAccounts::findOrCreate($data['name'], $data['email']);
        $crew->cleaners()->syncWithoutDetaching([$user->id]);

        if (! $user->wasRecentlyCreated) {
            return back()->with('success', "{$user->name} is on {$crew->name} too.");
        }

        $user->notify(new CleanerInvitation);

        return back()->with('success', "{$user->name} is on {$crew->name}. We’ve emailed them a link to choose their password; you can also copy it from here.");
    }

    /** Takes a cleaner off the team; one left without a team loses their account. */
    public function destroy(Crew $crew, User $user): RedirectResponse
    {
        abort_unless($user->isCleaner(), 404);
        $crew->cleaners()->detach($user->id);
        $where = $crew->solo ? 'the jobs app' : $crew->name;

        if (! $user->crews()->exists()) {
            $user->delete();

            return back()->with('success', "{$user->name} is no longer on {$where}, and their account is closed.");
        }

        return back()->with('success', "{$user->name} is no longer on {$where}.");
    }

    /** Sends a new invitation (the first one expired, or got lost). */
    public function invite(Crew $crew, User $user): RedirectResponse
    {
        $this->ensureOnCrew($crew, $user);
        $user->notify(new CleanerInvitation);

        return back()->with('success', "We’ve emailed {$user->name} a new link.");
    }

    /** A fresh invitation link for the owner to send another way (WhatsApp, a text). */
    public function link(Crew $crew, User $user): JsonResponse
    {
        $this->ensureOnCrew($crew, $user);

        return response()->json(['url' => CleanerAccounts::welcomeUrl($user)]);
    }

    private function ensureOnCrew(Crew $crew, User $user): void
    {
        abort_unless($user->isCleaner() && $crew->cleaners()->whereKey($user->id)->exists(), 404);
    }
}

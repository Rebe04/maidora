<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Crew;
use App\Models\User;
use App\Notifications\CleanerInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** The owner adds cleaners to a team (inviting the new ones) and takes them off it. */
class CrewCleanerController extends Controller
{
    public function store(Request $request, Crew $crew): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $user = User::query()->where('email', $email)->first();

        // A staff account isn't turned into a cleaner (and can't be added as one).
        if ($user !== null && ! $user->isCleaner()) {
            return back()->withErrors(['email' => 'That email belongs to someone who uses the admin. Use another email for their jobs app.']);
        }

        if ($user === null) {
            $user = User::query()->forceCreate([
                'name' => trim($data['name']),
                'email' => $email,
                // They choose their own from the invitation; nobody knows this one.
                'password' => Str::password(40),
                'role' => UserRole::Cleaner,
                // The owner added this address; the invitation link proves it works.
                'email_verified_at' => now(),
            ]);
            $user->notify(new CleanerInvitation(Password::broker()->createToken($user)));
            $message = "{$user->name} is on {$crew->name}. We’ve emailed them a link to choose their password.";
        } else {
            $message = "{$user->name} is on {$crew->name} too.";
        }

        $crew->cleaners()->syncWithoutDetaching([$user->id]);

        return back()->with('success', $message);
    }

    /** Takes a cleaner off the team; one left without a team loses their account. */
    public function destroy(Crew $crew, User $user): RedirectResponse
    {
        abort_unless($user->isCleaner(), 404);
        $crew->cleaners()->detach($user->id);

        if (! $user->crews()->exists()) {
            $user->delete();

            return back()->with('success', "{$user->name} is no longer on {$crew->name}, and their account is closed.");
        }

        return back()->with('success', "{$user->name} is no longer on {$crew->name}.");
    }

    /** Sends a new invitation (the first one expired, or got lost). */
    public function invite(Crew $crew, User $user): RedirectResponse
    {
        abort_unless($user->isCleaner() && $crew->cleaners()->whereKey($user->id)->exists(), 404);
        $user->notify(new CleanerInvitation(Password::broker()->createToken($user)));

        return back()->with('success', "We’ve emailed {$user->name} a new link.");
    }
}

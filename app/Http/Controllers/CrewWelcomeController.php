<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CleanerAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/** A cleaner's welcome link: a fresh password reset, if the link is still good. */
class CrewWelcomeController extends Controller
{
    public function __invoke(Request $request, string $user): RedirectResponse
    {
        $cleaner = User::query()->find($user);

        // Run out, already used, or for an account that's gone: the same answer for all.
        if (! $request->hasValidSignature() || $cleaner === null || ! $cleaner->isCleaner()
            || ! hash_equals(CleanerAccounts::fingerprint($cleaner), (string) $request->query('check'))) {
            return to_route('login')->with('status', 'That link has run out or was already used. If you’ve chosen your password, sign in below; if not, ask the office for a new link.');
        }

        return to_route('password.reset', ['token' => Password::broker()->createToken($cleaner), 'email' => $cleaner->email]);
    }
}

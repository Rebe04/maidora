<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateFormSettingsRequest;
use App\Models\JobApplication;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Who hears about each website form, what the visitor gets back, and the quote form's options (owner only). */
class FormSettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('admin/forms', [
            'forms' => Settings::forms(),
            // Where notifications go while a form has no addresses of its own.
            'fallbackRecipient' => Settings::business()['notification_email'],
            'retentionOptions' => Settings::RETENTION_OPTIONS,
            // Lowering the period deletes older applications at the next prune: say how many.
            'retentionImpact' => collect(Settings::RETENTION_OPTIONS)->mapWithKeys(fn (int $months) => [
                $months => JobApplication::where('created_at', '<', now()->subMonths($months))->count(),
            ]),
            'maxRecipients' => UpdateFormSettingsRequest::MAX_RECIPIENTS,
        ]);
    }

    public function update(UpdateFormSettingsRequest $request): RedirectResponse
    {
        Settings::set($request->settings());

        return back()->with('success', 'Form settings saved.');
    }
}

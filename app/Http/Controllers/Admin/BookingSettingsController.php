<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateBookingSettingsRequest;
use App\Models\Crew;
use App\Models\Service;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** How online booking works: on or off, arrival windows, notice, travel time, cancellations (owner only). */
class BookingSettingsController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('admin/bookings/settings', [
            'settings' => Settings::bookings(),
            'fallbackRecipient' => Settings::business()['notification_email'],
            'maxRecipients' => UpdateBookingSettingsRequest::MAX_RECIPIENTS,
            'setup' => self::setup(),
        ]);
    }

    public function update(UpdateBookingSettingsRequest $request): RedirectResponse
    {
        Settings::set($request->settings());

        return back()->with('success', 'Booking settings saved.');
    }

    /**
     * What online booking needs before it can be switched on: a team with
     * working hours and a published service that can be booked (it has an hourly rate).
     *
     * @return array{crews: int, bookableServices: int, ready: bool}
     */
    public static function setup(): array
    {
        $crews = Crew::query()->active()->whereHas('hours')->count();
        $services = Service::query()->published()->where('is_bookable', true)->whereNotNull('hourly_rate')->count();

        return ['crews' => $crews, 'bookableServices' => $services, 'ready' => $crews > 0 && $services > 0];
    }
}

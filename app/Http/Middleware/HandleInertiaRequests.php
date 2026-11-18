<?php

namespace App\Http\Middleware;

use App\Content\PageRepository;
use App\Enums\ApplicationStatus;
use App\Enums\BookingStatus;
use App\Enums\MessageStatus;
use App\Enums\QuoteStatus;
use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use App\Support\Settings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'can' => [
                    'manageSettings' => (bool) $request->user()?->can('manage-settings'),
                    'deleteContent' => (bool) $request->user()?->can('delete-content'),
                ],
            ],
            // New items per inbox, for the admin menu's badges (only in the panel, only for the team).
            'inbox' => fn () => $request->is('admin', 'admin/*', 'settings/*') && $request->user()?->can('access-admin') ? [
                'quotes' => QuoteRequest::where('status', QuoteStatus::New)->count(),
                'messages' => ContactMessage::where('status', MessageStatus::New)->count(),
                'applications' => JobApplication::where('status', ApplicationStatus::New)->count(),
                // Booking requests waiting for the team to confirm or decline them.
                'bookings' => Booking::where('status', BookingStatus::Pending)->count(),
            ] : null,
            // Hidden pages and home sections, so the public menus and quote buttons skip them.
            'site' => fn () => app(PageRepository::class)->navigation(Settings::bookings()['enabled']),
            // Lets the SSR server resolve `route()` the same way the browser does.
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }
}

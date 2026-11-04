<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Customer;
use App\Models\JobApplication;
use App\Models\QuoteRequest;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\Conversions\Events\ConversionHasBeenCompletedEvent;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::model('area', ServiceArea::class);

        // Signed links and emails always point at the real site, over https, whatever a request's headers say.
        if ($this->app->isProduction()) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }

        // Short, stable type names for notes (not enforced: Media Library keeps its class names).
        Relation::morphMap([
            'quote' => QuoteRequest::class,
            'message' => ContactMessage::class,
            'application' => JobApplication::class,
            'booking' => Booking::class,
            'customer' => Customer::class,
        ]);

        Gate::define('access-admin', fn (User $user) => $user->isStaff());
        Gate::define('access-crew', fn (User $user) => $user->isCleaner());
        Gate::define('access-settings', fn (User $user) => ! $user->isCleaner());
        Gate::define('manage-settings', fn (User $user) => $user->isOwner());
        // Editors create, edit and publish content; only the owner deletes it.
        Gate::define('delete-content', fn (User $user) => $user->isOwner());

        // The large WebP set is generated on the queue, after the asset was saved:
        // refresh cached pages once it exists so they switch to the responsive images.
        Event::listen(ConversionHasBeenCompletedEvent::class, fn () => ContentCache::flush());
    }
}

<?php

use App\Content\PageSchemas;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AnotherWeeklyDayController;
use App\Http\Controllers\Admin\ApplicationInboxController;
use App\Http\Controllers\Admin\AssetController;
use App\Http\Controllers\Admin\BookingController;
use App\Http\Controllers\Admin\BookingSettingsController;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CrewCleanerController;
use App\Http\Controllers\Admin\CrewController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FormSettingsController;
use App\Http\Controllers\Admin\JobApplicationController;
use App\Http\Controllers\Admin\MessageInboxController;
use App\Http\Controllers\Admin\NoteController;
use App\Http\Controllers\Admin\PageEditorController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\PriceController;
use App\Http\Controllers\Admin\QuoteInboxController;
use App\Http\Controllers\Admin\SeriesController;
use App\Http\Controllers\Admin\ServiceAreaController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\TimeOffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'can:access-admin'])->prefix('admin')->group(function () {
    // Keeps the starter kit's `dashboard` name so its post-login redirects land here.
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    // Linked from the notification email; the signature limits it to that link and its lifetime.
    Route::get('applications/{application}/cv', [JobApplicationController::class, 'cv'])->middleware('signed')->name('admin.applications.cv');

    // Inboxes: what arrives from the website's forms. `export` is registered before `{id}` so it isn't read as one.
    foreach ([
        'quotes' => [QuoteInboxController::class, 'quote'],
        'messages' => [MessageInboxController::class, 'message'],
        'applications' => [ApplicationInboxController::class, 'application'],
    ] as $inbox => [$controller, $parameter]) {
        Route::prefix($inbox)->name("admin.{$inbox}.")->controller($controller)->group(function () use ($parameter) {
            Route::get('/', 'index')->name('index');
            Route::get('export', 'export')->name('export');
            Route::get("{{$parameter}}", 'show')->whereNumber($parameter)->name('show');
            Route::patch("{{$parameter}}", 'update')->whereNumber($parameter)->name('update');
            Route::delete("{{$parameter}}", 'destroy')->whereNumber($parameter)->middleware('can:delete-content')->name('destroy');
        });
    }
    Route::post('{inbox}/{id}/notes', [NoteController::class, 'store'])->whereIn('inbox', ['quotes', 'messages', 'applications', 'bookings', 'customers'])->whereNumber('id')->name('admin.notes.store');

    // Bookings. `export`, `availability` and `create` are registered before `{booking}` (numbers only anyway).
    Route::prefix('bookings')->name('admin.bookings.')->controller(BookingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('export', 'export')->name('export');
        Route::get('calendar', 'calendar')->name('calendar');
        Route::get('run-sheet', 'runSheet')->name('run-sheet');
        Route::get('availability', 'availability')->name('availability');
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{booking}', 'show')->whereNumber('booking')->name('show');
        Route::patch('{booking}', 'update')->whereNumber('booking')->name('update');
        Route::patch('{booking}/status', 'status')->whereNumber('booking')->name('status');
        Route::post('{booking}/move', 'move')->whereNumber('booking')->name('move');
        Route::post('{booking}/series', [SeriesController::class, 'store'])->whereNumber('booking')->name('series.store');
        Route::post('{booking}/another-day', AnotherWeeklyDayController::class)->whereNumber('booking')->name('another-day');
        Route::delete('{booking}', 'destroy')->whereNumber('booking')->middleware('can:delete-content')->name('destroy');
    });

    // Regular cleans.
    Route::patch('series/{series}/status', [SeriesController::class, 'status'])->whereNumber('series')->name('admin.series.status');
    Route::patch('series/{series}', [SeriesController::class, 'update'])->whereNumber('series')->name('admin.series.update');

    Route::prefix('customers')->name('admin.customers.')->controller(CustomerController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('lookup', 'lookup')->name('lookup');
        Route::get('{customer}', 'show')->whereNumber('customer')->name('show');
        Route::put('{customer}', 'update')->whereNumber('customer')->name('update');
        // Scoped: the address must be one of this customer's.
        Route::put('{customer}/addresses/{address}', 'updateAddress')->whereNumber(['customer', 'address'])->scopeBindings()->name('addresses.update');
        Route::post('{customer}/anonymize', 'anonymize')->whereNumber('customer')->middleware('can:delete-content')->name('anonymize');
        Route::delete('{customer}', 'destroy')->whereNumber('customer')->middleware('can:delete-content')->name('destroy');
    });
    Route::delete('notes/{note}', [NoteController::class, 'destroy'])->name('admin.notes.destroy');

    Route::get('pages', [PageEditorController::class, 'index'])->name('admin.pages.index');
    Route::prefix('pages/{key}')->whereIn('key', PageSchemas::keys())->name('admin.pages.')->controller(PageEditorController::class)->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::get('preview', 'preview')->name('preview');
        Route::put('draft', 'saveDraft')->name('draft');
        Route::delete('draft', 'discard')->name('discard');
        Route::post('publish', 'publish')->name('publish');
        Route::put('seo', 'updateSeo')->name('seo');
        Route::put('visibility', 'updateVisibility')->name('visibility');
        Route::post('revisions/{revision}/restore', 'restore')->name('restore');
    });

    // `order` is registered before the resource so it isn't read as a {service} id.
    Route::put('services/order', [ServiceController::class, 'reorder'])->name('admin.services.reorder');
    Route::patch('services/{service}/publish', [ServiceController::class, 'publish'])->name('admin.services.publish');
    Route::delete('services/{service}', [ServiceController::class, 'destroy'])->middleware('can:delete-content')->name('admin.services.destroy');
    Route::resource('services', ServiceController::class)->except(['show', 'destroy'])->names('admin.services');

    Route::prefix('prices')->name('admin.prices.')->controller(PriceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        // Whether prices show, and the discounts, are business settings: owner only (§7.5).
        Route::put('settings', 'updateSettings')->middleware('can:manage-settings')->name('settings');
        Route::post('extras', 'storeExtra')->name('extras.store');
        // `order` is registered before `{extra}` so it isn't read as an id.
        Route::put('extras/order', 'reorderExtras')->name('extras.reorder');
        Route::put('extras/{extra}', 'updateExtra')->name('extras.update');
        Route::delete('extras/{extra}', 'destroyExtra')->middleware('can:delete-content')->name('extras.destroy');
    });

    Route::prefix('blog')->name('admin.blog.')->group(function () {
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->middleware('can:delete-content')->name('categories.destroy');

        Route::get('/', [PostController::class, 'index'])->name('index');
        Route::get('create', [PostController::class, 'create'])->name('create');
        Route::get('preview', [PostController::class, 'preview'])->name('preview');
        Route::post('/', [PostController::class, 'store'])->name('store');
        Route::get('{post}/edit', [PostController::class, 'edit'])->name('edit');
        Route::put('{post}', [PostController::class, 'update'])->name('update');
        Route::delete('{post}', [PostController::class, 'destroy'])->middleware('can:delete-content')->name('destroy');
    });

    Route::get('faqs', [FaqController::class, 'index'])->name('admin.faqs.index');
    Route::post('faqs', [FaqController::class, 'store'])->name('admin.faqs.store');
    Route::put('faqs/order', [FaqController::class, 'reorder'])->name('admin.faqs.reorder');
    Route::put('faqs/{faq}', [FaqController::class, 'update'])->name('admin.faqs.update');
    Route::delete('faqs/{faq}', [FaqController::class, 'destroy'])->middleware('can:delete-content')->name('admin.faqs.destroy');

    Route::get('service-areas', [ServiceAreaController::class, 'index'])->name('admin.areas.index');
    Route::post('service-areas', [ServiceAreaController::class, 'store'])->name('admin.areas.store');
    Route::put('service-areas/{area}', [ServiceAreaController::class, 'update'])->name('admin.areas.update');
    Route::delete('service-areas/{area}', [ServiceAreaController::class, 'destroy'])->middleware('can:delete-content')->name('admin.areas.destroy');

    Route::get('media', [AssetController::class, 'index'])->name('admin.media.index');
    Route::get('media/picker', [AssetController::class, 'picker'])->name('admin.media.picker');
    Route::post('media', [AssetController::class, 'store'])->name('admin.media.store');
    Route::put('media/{asset}', [AssetController::class, 'update'])->name('admin.media.update');
    Route::post('media/{asset}/replace', [AssetController::class, 'replace'])->name('admin.media.replace');
    Route::delete('media/{asset}', [AssetController::class, 'destroy'])->middleware('can:delete-content')->name('admin.media.destroy');

    Route::get('forms', [FormSettingsController::class, 'edit'])->name('admin.forms.edit');
    Route::put('forms', [FormSettingsController::class, 'update'])->name('admin.forms.update');

    // Online booking set-up (owner only): how it works, the teams and their hours, time off.
    Route::middleware('can:manage-settings')->group(function () {
        Route::get('bookings/settings', [BookingSettingsController::class, 'edit'])->name('admin.bookings.settings.edit');
        Route::put('bookings/settings', [BookingSettingsController::class, 'update'])->name('admin.bookings.settings.update');
        Route::get('crews', [CrewController::class, 'index'])->name('admin.crews.index');
        Route::post('crews', [CrewController::class, 'store'])->name('admin.crews.store');
        Route::put('crews/{crew}', [CrewController::class, 'update'])->name('admin.crews.update');
        Route::delete('crews/{crew}', [CrewController::class, 'destroy'])->name('admin.crews.destroy');
        Route::post('crews/{crew}/cleaners', [CrewCleanerController::class, 'store'])->name('admin.crews.cleaners.store');
        Route::post('crews/{crew}/cleaners/{user}/invite', [CrewCleanerController::class, 'invite'])->middleware('throttle:6,1')->name('admin.crews.cleaners.invite');
        Route::get('crews/{crew}/cleaners/{user}/link', [CrewCleanerController::class, 'link'])->middleware('throttle:20,1')->name('admin.crews.cleaners.link');
        Route::delete('crews/{crew}/cleaners/{user}', [CrewCleanerController::class, 'destroy'])->name('admin.crews.cleaners.destroy');
        Route::post('time-off', [TimeOffController::class, 'store'])->name('admin.time-off.store');
        Route::delete('time-off/{timeOff}', [TimeOffController::class, 'destroy'])->name('admin.time-off.destroy');
    });

    Route::get('business', [BusinessSettingsController::class, 'edit'])->name('admin.business.edit');
    Route::put('business', [BusinessSettingsController::class, 'update'])->name('admin.business.update');
});

<?php

use App\Content\ReservedSlugs;
use App\Http\Controllers\BlogFeedController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\CrewPortalController;
use App\Http\Controllers\CrewWelcomeController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\ManageBookingController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\QuoteRequestController;
use App\Http\Middleware\EnsureBookingsEnabled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('services', [PageController::class, 'services'])->name('services.index');
Route::get('prices', [PageController::class, 'prices'])->name('prices');
Route::get('about', [PageController::class, 'about'])->name('about');
Route::get('careers', [PageController::class, 'careers'])->name('careers');
Route::get('contact', [PageController::class, 'contact'])->name('contact');
Route::get('blog', [PageController::class, 'blog'])->name('blog');
Route::get('blog/feed.xml', BlogFeedController::class)->name('blog.feed');
Route::get('blog/category/{slug}', [PageController::class, 'blogCategory'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('blog.category');
Route::get('blog/{slug}', [PageController::class, 'blogPost'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('blog.post');
Route::get('privacy-policy', [PageController::class, 'privacy'])->name('privacy');

Route::post('quote', [QuoteRequestController::class, 'store'])->middleware('throttle:5,1')->name('quote.store');
Route::post('contact', [ContactMessageController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');
Route::post('careers', [JobApplicationController::class, 'store'])->middleware('throttle:3,10')->name('careers.store');

// Online booking: 404 while the owner has it switched off.
Route::middleware(EnsureBookingsEnabled::class)->group(function () {
    Route::get('book', [PageController::class, 'book'])->name('book');
    Route::get('book/availability', [BookingController::class, 'availability'])->middleware('throttle:60,1')->name('book.availability');
    Route::post('book', [BookingController::class, 'store'])->middleware('throttle:5,1')->name('book.store');
});

// A customer's own booking, from the signed link in their emails (works whether or not online booking is on).
Route::prefix('bookings/{reference}')->where(['reference' => 'MD-[A-Z0-9]{5}'])->name('bookings.manage')->group(function () {
    Route::get('manage', [ManageBookingController::class, 'show'])->middleware('signed')->name('');
    Route::get('availability', [ManageBookingController::class, 'availability'])->middleware('throttle:60,1')->name('.availability');
    Route::post('reschedule', [ManageBookingController::class, 'reschedule'])->middleware(['signed', 'throttle:10,1'])->name('.reschedule');
    Route::post('cancel', [ManageBookingController::class, 'cancel'])->middleware(['signed', 'throttle:10,1'])->name('.cancel');
});

// Wherever a signed-in person is sent "home": the admin, or a cleaner's jobs.
Route::get('dashboard', fn (Request $request) => redirect($request->user()?->isCleaner() ? '/crew' : '/admin'));

// A new cleaner's way in (from their invitation): on to choosing a password.
Route::get('welcome/{user}', CrewWelcomeController::class)->middleware(['guest', 'throttle:6,1'])->name('crew.welcome');

// "My jobs": cleaners' own page (no admin).
Route::middleware(['auth', 'verified', 'can:access-crew'])->prefix('crew')->name('crew.')->group(function () {
    Route::get('/', [CrewPortalController::class, 'index'])->name('index');
    Route::get('jobs/{booking}', [CrewPortalController::class, 'show'])->name('job');
    Route::post('jobs/{booking}/start', [CrewPortalController::class, 'start'])->name('start');
    Route::post('jobs/{booking}/finish', [CrewPortalController::class, 'finish'])->name('finish');
    Route::post('jobs/{booking}/note', [CrewPortalController::class, 'note'])->middleware('throttle:20,1')->name('note');
});

require __DIR__.'/admin.php';
require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Must stay last: top-level slugs resolve to services (or their old URLs).
// Reserved paths are excluded so they 404 normally instead of hitting this GET-only route.
Route::get('{slug}', [PageController::class, 'service'])
    ->where('slug', '(?!(?:'.implode('|', array_map('preg_quote', ReservedSlugs::ALL)).')$)[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('services.show');

// Everything else (deeper paths, reserved words without a page yet) 404s inside the web
// middleware, so the error page keeps Inertia's asset version and the shared props.
// Any method (`Route::fallback()` is GET-only, which turns a POST to an unknown URL into a 405).
Route::any('{fallbackPlaceholder}', fn () => abort(404))->where('fallbackPlaceholder', '.*')->fallback();

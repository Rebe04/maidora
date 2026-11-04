<?php

namespace App\Http;

use App\Content\PublicPages;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Branded error pages (the Inertia `error` component) for the statuses a
 * visitor can meet. Wired in `bootstrap/app.php` through `withExceptions()->respond()`.
 */
final class ErrorPage
{
    public const STATUSES = [403, 404, 500, 503];

    public static function respond(Response $response, Throwable $exception, Request $request): Response
    {
        $status = $response->getStatusCode();

        // A form left open too long: back to it with a note, instead of a dead end. 303 so a
        // PUT/DELETE is followed by a GET (Inertia's middleware, which usually does this, has already run).
        if ($status === 419) {
            return back(303)->with('error', 'This page expired, so nothing was sent. Please try again.');
        }

        // The admin keeps Laravel's own errors (Inertia shows them in a dialog over the admin).
        if (! in_array($status, self::STATUSES, true) || $request->is('admin', 'admin/*')) {
            return $response;
        }

        // In development Laravel's own page explains the problem; a 404 is clear enough either way.
        if ($status !== 404 && config('app.debug')) {
            return $response;
        }

        // API and other JSON clients keep Laravel's JSON errors.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $response;
        }

        $page = Inertia::render('error', ['status' => $status, ...self::siteProps()])
            ->toResponse($request)
            ->setStatusCode($status);

        // `php artisan down --retry=60` tells clients when to come back.
        if ($response->headers->has('Retry-After')) {
            $page->headers->set('Retry-After', $response->headers->get('Retry-After'));
        }

        return $page;
    }

    /**
     * The layout's props (menu, footer). The error may be the database itself,
     * so the page then renders without services or contact details.
     *
     * @return array{services: list<array<string, mixed>>, contact: array<string, string>}
     */
    private static function siteProps(): array
    {
        try {
            return app(PublicPages::class)->site();
        } catch (Throwable) {
            return ['services' => [], 'contact' => []];
        }
    }
}

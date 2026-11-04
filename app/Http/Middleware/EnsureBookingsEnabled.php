<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While online booking is switched off, its public pages don't exist. */
class EnsureBookingsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Settings::bookings()['enabled'], 404);

        return $next($request);
    }
}

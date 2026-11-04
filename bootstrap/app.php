<?php

use App\Http\ErrorPage;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Rich-text documents keep their spaces: trimming each text node would glue
        // "bold " + "rest" into "boldrest". Scoped to the page editor's payload
        // (`content.{section}.{field}.content.….text`) and blog posts (`body.content.….text`);
        // a new rich-text form needs its own entry.
        $middleware->trimStrings(except: ['content.*.content.*.text', 'body.*.text']);

        // Behind Cloudflare (and Forge's nginx) the visitor's address and https come in forwarded
        // headers; without this, rate limits would count every visitor as one and signed links
        // (built as https) wouldn't match. The last forwarded address is the one the proxy saw.
        // The host is never taken from a header (links always use APP_URL in production, see AppServiceProvider).
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(ErrorPage::respond(...));
    })->create();

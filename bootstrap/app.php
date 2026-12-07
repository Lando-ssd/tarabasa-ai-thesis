<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Render terminates TLS at its own edge proxy and forwards plain
        // HTTP internally — without this, Laravel can't tell the request
        // was actually HTTPS, which breaks secure-cookie flags and any
        // absolute URL generation that checks $request->secure().
        //
        // The forwarded HOST header is deliberately NOT trusted: trusting it let anyone choose the address written into
        // password reset and confirmation emails. The host the system uses comes from APP_URL instead (see
        // App\Support\PublicUrl, App\Http\Middleware\CanonicalHost and tests/Feature/HostHeaderTest.php).
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );

        // First of all: with an https APP_URL, every request is treated as sent to that host (does nothing otherwise).
        $middleware->prepend(\App\Http\Middleware\CanonicalHost::class);

        // A list in a page address is refused everywhere (it used to crash a few screens).
        $middleware->append(\App\Http\Middleware\RejectNestedQuery::class);

        // Frame protection, referrer and microphone policy, no-store for signed-in pages (see the class).
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // The child's "are you signed in?" check must run BEFORE Laravel looks up the activity in the address.
        // It is a custom check, so Laravel did not know its place and looked the activity up first: someone
        // who was not signed in got "not found" for an activity number that does not exist but a redirect
        // to sign in for one that does, which let them count which numbers exist.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\EnsureLearnerLoggedIn::class,
        );

        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'teacher' => \App\Http\Middleware\EnsureUserIsTeacher::class,
            'teacher.active' => \App\Http\Middleware\EnsureTeacherIsActive::class,
            'parent' => \App\Http\Middleware\EnsureUserIsParent::class,
            // A parent's own screens in the language they chose (config/parent_ui.php).
            'parent.language' => \App\Http\Middleware\SetParentLanguage::class,
            'learner.auth' => \App\Http\Middleware\EnsureLearnerLoggedIn::class,
            'learner.diagnostic' => \App\Http\Middleware\EnsureDiagnosticComplete::class,
            // API-only counterpart of 'learner.diagnostic' — same rule
            // (can't reach the dashboard/activities/games until the
            // diagnostic is complete), but responds with real JSON
            // (needs_diagnostic: true) instead of a Blade redirect, since
            // a mobile client has no concept of one.
            'learner.diagnostic.api' => \App\Http\Middleware\EnsureDiagnosticCompleteApi::class,
            // Which kind of person a phone token belongs to (learner, teacher or parent), so one kind of token can never reach another's routes.
            'token.actor' => \App\Http\Middleware\EnsureTokenActor::class,
            // At most a few requests that score a recording INSIDE the request at once, so web workers stay free (see the class).
            'scoring.slots' => \App\Http\Middleware\LimitScoringWorkers::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A PIN typed into a form that fails validation must not be written into the next page.
        $exceptions->dontFlash(['pin', 'pin_confirmation']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A confirmation link that is expired, cut short or changed says so in words and offers a new one,
        // instead of the plain "forbidden" page.
        $exceptions->render(function (\Illuminate\Routing\Exceptions\InvalidSignatureException $e, Request $request) {
            if ($request->routeIs('verification.verify') && ! $request->expectsJson()) {
                return response()->view('auth.verify-link-problem', [], 403);
            }
        });
    })->create();

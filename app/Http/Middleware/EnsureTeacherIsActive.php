<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTeacherIsActive
{
    /**
     * The real security boundary: a teacher may look around every screen, but anything that touches real learners or the
     * AI writer needs a verified license and, when plans are switched on, a plan (Teacher::canTeach, the panel's revision of
     * December 2026). It is checked here on the server whatever the screen shows.
     *
     * The website goes back and opens the Unlock window at the teacher's next step (license, waiting, or plans), so a locked
     * button "pops the plan" instead of showing an error page. The phone app and the background calls get a JSON 403 with
     * `locked` saying which step is missing.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $teacher = $request->user()?->teacher;

        if (! $teacher || ! $teacher->canTeach()) {
            $needsLicense = ! $teacher || $teacher->status !== 'Active';
            $message = $needsLicense
                ? 'This opens once your license is verified and you have a plan.'
                : 'This opens with a plan. Choose one to continue.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message, 'locked' => $needsLicense ? 'license' : 'plan'], 403);
            }

            return back()->with('unlock', 'locked');
        }

        return $next($request);
    }
}

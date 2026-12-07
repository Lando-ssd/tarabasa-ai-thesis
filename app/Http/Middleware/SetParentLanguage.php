<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ParentScreenSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Words a signed-in parent's page or answer in the language they chose. Does nothing for anyone else. */
class SetParentLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->user_type === 'Parent') {
            app()->setLocale(ParentScreenSettings::of($user)['language']);
        }

        return $next($request);
    }
}

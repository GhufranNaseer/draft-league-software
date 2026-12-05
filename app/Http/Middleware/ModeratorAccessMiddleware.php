<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ModeratorAccessMiddleware
{
    /**
     * Handle an incoming request for the Moderator Screen.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user || ! $user->canViewModeratorScreen()) {
            abort(403, 'Unauthorized. Moderator access required.');
        }

        return $next($request);
    }
}

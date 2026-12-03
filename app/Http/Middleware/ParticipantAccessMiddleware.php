<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ParticipantAccessMiddleware
{
    /**
     * Handle an incoming request for Participants Management routes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = Auth::user();

        if (! $user || ! $user->canManageParticipants()) {
            abort(403, 'Unauthorized. Participants access required.');
        }

        return $next($request);
    }
}

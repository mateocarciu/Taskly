<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasTeam
{
    /**
     * Privileged users without a team are sent to create or pick one; members wait to be added.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->team_id === null) {
            return $user->isPrivileged()
                ? redirect()->route('teams.index')
                : redirect()->route('teams.pending');
        }

        return $next($request);
    }
}

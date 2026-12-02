<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * Restrict a route to users with one of the requested role names.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $role = mb_strtolower(trim((string) $request->user()?->rol?->nombre));
        $allowedRoles = array_map(mb_strtolower(...), $roles);

        if (! in_array($role, $allowedRoles, true)) {
            abort(Response::HTTP_FORBIDDEN, 'No tienes permiso para acceder a este recurso.');
        }

        return $next($request);
    }
}

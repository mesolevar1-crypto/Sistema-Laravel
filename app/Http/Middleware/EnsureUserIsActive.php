<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Rechaza las peticiones de cuentas desactivadas aunque su token siga vigente.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario) {
            $usuario->loadMissing('persona');

            if ((int) $usuario->estado !== 1 || (int) ($usuario->persona?->estado ?? 0) !== 1) {
                return response()->json(['message' => 'La cuenta está inactiva.'], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }
}

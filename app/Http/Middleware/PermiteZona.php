<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermiteZona
{
    /**
     * Bloquea las zonas que la cuenta de demostración no tiene autorizadas.
     */
    public function handle(Request $request, Closure $next, string $zona): Response
    {
        if (! $request->user()?->puedeVerZona($zona)) {
            return response()->json([
                'message' => 'Esta zona no está disponible para tu cuenta',
            ], 403);
        }

        return $next($request);
    }
}

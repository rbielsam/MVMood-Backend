<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PermiteEscritura
{
    /**
     * Bloquea la escritura cuando la cuenta de demostración la tiene desactivada.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->puedeEscribir()) {
            return response()->json([
                'message' => 'La cuenta de demostración no puede realizar esta acción',
            ], 403);
        }

        return $next($request);
    }
}

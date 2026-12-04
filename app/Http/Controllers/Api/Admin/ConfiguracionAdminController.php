<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Support\Configuracion;
use Illuminate\Http\Request;

class ConfiguracionAdminController extends Controller
{
    public function show()
    {
        return response()
            ->json([
                'nieve' => Configuracion::nieve(),
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'nieve' => 'required|boolean',
        ], [
            'nieve.required' => 'Indica si el efecto nieve debe estar activo',
            'nieve.boolean' => 'El valor del efecto nieve no es válido',
        ]);

        Configuracion::guardarNieve((bool) $validated['nieve']);

        return response()->json([
            'nieve' => (bool) $validated['nieve'],
            'message' => 'Configuración actualizada',
        ]);
    }
}

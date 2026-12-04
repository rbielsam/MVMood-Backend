<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Configuracion;

class ConfiguracionController extends Controller
{
    public function show()
    {
        return response()
            ->json([
                'nieve' => Configuracion::nieve(),
            ])
            ->header('Cache-Control', 'no-store');
    }
}

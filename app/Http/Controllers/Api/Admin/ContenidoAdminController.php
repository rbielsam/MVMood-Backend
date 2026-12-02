<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comentario;
use App\Models\Publicacion;

class ContenidoAdminController extends Controller
{
    public function destroyPublicacion($uuid)
    {
        Publicacion::findOrFail($uuid)->delete();

        return response()->json([
            'message' => 'Publicación eliminada',
        ]);
    }

    public function destroyComentario($uuid)
    {
        Comentario::findOrFail($uuid)->delete();

        return response()->json([
            'message' => 'Comentario eliminado',
        ]);
    }
}

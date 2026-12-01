<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comentario;
use App\Models\Publicacion;
use App\Support\Comunidades;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ComentarioController extends Controller
{
    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, $uuid)
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'El admin no puede crear un comentario',
            ], 403);
        }

        $publicacion = Publicacion::findOrFail($uuid);

        if (Comunidades::delUsuario($user) === []) {
            return response()->json([
                'message' => 'No perteneces a ninguna comunidad',
            ], 403);
        }

        if (! Comunidades::puedeVer($user, $publicacion->comunidad)) {
            abort(404);
        }

        $request->validate([
            'contenido' => 'required|string|max:500',
        ], [
            'contenido.required' => 'El contenido es obligatorio',
            'contenido.max' => 'El contenido no puede superar los 500 caracteres',
        ]);

        $comentario = Comentario::create([
            'publicacion_id' => $publicacion->id,
            'user_id' => Auth::id(),
            'contenido' => $request->contenido,
        ]);

        return response()->json([
            'message' => 'El comentario se ha creado correctamente',
            'comentario' => $comentario->load('user:id,nickname,foto_perfil'),
        ], 201);
    }

    public function eliminar($uuid)
    {
        $comentario = Comentario::findOrFail($uuid);

        if ($comentario->user_id !== Auth::id() && ! Auth::user()->isAdmin()) {
            return response()->json([
                'message' => 'No puedes eliminar un comentario que no es tuyo',
            ], 403);
        }

        $comentario->delete();

        return response()->json([
            'message' => 'El comentario se ha eliminado correctamente',
        ], 200);
    }
}

<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserWhitelist;
use App\Support\Comunidades;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WhitelistAdminController extends Controller
{
    public function index()
    {
        $correos = UserWhitelist::orderBy('email')->paginate(20)->withQueryString();

        $correos->getCollection()->transform(fn (UserWhitelist $correo) => [
            'id' => $correo->id,
            'email' => $correo->email,
            'comunidades' => $correo->comunidades ?? [],
            'used_at' => $correo->used_at,
            'created_at' => $correo->created_at,
        ]);

        return response()->json($correos);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email|max:255|unique:user_whitelist,email',
            'comunidades' => 'required|array|min:1',
            'comunidades.*' => Rule::in(Comunidades::asignablesWhitelist()),
        ], [
            'email.required' => 'El email es obligatorio',
            'email.email' => 'El email debe ser válido',
            'email.unique' => 'Ese correo ya está autorizado',
            'comunidades.required' => 'Elige al menos una comunidad',
            'comunidades.min' => 'Elige al menos una comunidad',
            'comunidades.*.in' => 'Alguna comunidad no es válida',
        ]);

        $correo = UserWhitelist::create([
            'email' => $validated['email'],
            'comunidades' => array_values(array_unique($validated['comunidades'])),
        ]);

        return response()->json([
            'message' => 'Correo autorizado',
            'correo' => [
                'id' => $correo->id,
                'email' => $correo->email,
                'comunidades' => $correo->comunidades,
                'used_at' => $correo->used_at,
            ],
        ], 201);
    }

    public function destroy($id)
    {
        UserWhitelist::findOrFail($id)->delete();

        return response()->json([
            'message' => 'Correo eliminado de la lista',
        ]);
    }
}

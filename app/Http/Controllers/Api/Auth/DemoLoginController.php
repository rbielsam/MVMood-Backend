<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Comunidades;

class DemoLoginController extends Controller
{
    public function login()
    {
        if (! config('demo.enabled')) {
            return $this->noDisponible();
        }

        $user = User::where('email', config('demo.email'))
            ->where('rol', 'demo')
            ->first();

        if (! $user || $user->isBanned() || ! $user->hasVerifiedEmail()) {
            return $this->noDisponible();
        }

        $horas = max(1, (int) config('demo.token_hours', 8));

        $user->tokens()->where('expires_at', '<', now())->delete();

        $token = $user->createToken('demo', ['*'], now()->addHours($horas))->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'nickname' => $user->nickname,
                'email' => $user->email,
                'rol' => $user->rol,
                'comunidades' => Comunidades::delUsuario($user),
                'permisos' => $user->permisosNormalizados(),
            ],
        ], 200);
    }

    private function noDisponible()
    {
        return response()->json([
            'message' => 'La demo no está disponible en este momento',
        ], 403);
    }
}

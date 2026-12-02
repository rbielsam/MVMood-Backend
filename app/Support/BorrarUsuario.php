<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserWhitelist;

/**
 * Borrado de una cuenta con todo lo que depende de ella.
 *
 * Lo usan el propio usuario (perfil) y el panel de administración.
 */
final class BorrarUsuario
{
    public static function ejecutar(User $user): void
    {
        $user->chats()->delete();
        $user->comentarios()->delete();
        $user->likes()->delete();
        $user->publicaciones()->delete();
        $user->tokens()->delete();

        $email = $user->email;
        $user->delete();

        UserWhitelist::where('email', $email)->delete();
    }
}

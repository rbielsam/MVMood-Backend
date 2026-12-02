<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Regla común para decidir qué chats se quedan sin comunidad en común.
 *
 * El comando de limpieza y el panel de administración la comparten para
 * que no puedan borrar cosas distintas.
 */
final class LimpiezaChats
{
    /**
     * Indica si un chat debe borrarse.
     *
     * @param  array<string, array<int, string>>  $comunidadesPorUsuario
     *                                                                    Comunidades que se usan en lugar de las guardadas, por id de usuario.
     */
    public static function debeBorrarse(Chat $chat, array $comunidadesPorUsuario = []): bool
    {
        if ($chat->usuarios->contains(fn (User $usuario) => $usuario->isAdmin())) {
            return false;
        }

        $comunes = null;

        foreach ($chat->usuarios as $usuario) {
            $propias = $comunidadesPorUsuario[$usuario->id] ?? Comunidades::delUsuario($usuario);

            $comunes = $comunes === null
                ? $propias
                : array_intersect($comunes, $propias);
        }

        return empty($comunes);
    }

    /**
     * Chats del usuario que se borrarían si tuviera las comunidades indicadas.
     *
     * @param  array<int, string>  $comunidadesNuevas
     * @return Collection<int, Chat>
     */
    public static function afectadosPor(User $user, array $comunidadesNuevas): Collection
    {
        return $user->chats()
            ->with('usuarios')
            ->get()
            ->filter(fn (Chat $chat) => self::debeBorrarse($chat, [$user->id => $comunidadesNuevas]))
            ->values();
    }
}

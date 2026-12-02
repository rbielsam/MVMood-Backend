<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserComunidad;

/**
 * Utilidades para trabajar con las comunidades de un usuario.
 *
 * El administrador no tiene filas en user_comunidad: pertenece a todo el catálogo.
 */
final class Comunidades
{
    public static function catalogo(): array
    {
        return config('comunidades', []);
    }

    /**
     * Comunidades que puede elegir un correo externo en la whitelist.
     *
     * La comunidad demo se reserva a la cuenta de demostración y al panel.
     *
     * @return array<int, string>
     */
    public static function asignablesWhitelist(): array
    {
        return array_values(array_diff(self::catalogo(), ['demo']));
    }

    public static function delUsuario(User $user): array
    {
        if ($user->isAdmin()) {
            return self::catalogo();
        }

        $comunidades = UserComunidad::where('user_id', $user->id)
            ->pluck('comunidad')
            ->all();

        // Se devuelven en el orden del catálogo para que la primera sea la de por defecto.
        return array_values(array_filter(
            self::catalogo(),
            fn ($comunidad) => in_array($comunidad, $comunidades, true)
        ));
    }

    public static function porDefecto(User $user): string
    {
        $comunidades = self::delUsuario($user);

        return $comunidades[0] ?? (self::catalogo()[0] ?? '');
    }

    public static function puedeVer(User $user, string $comunidad): bool
    {
        return in_array($comunidad, self::delUsuario($user), true);
    }

    public static function comparten(User $a, User $b): bool
    {
        return array_intersect(self::delUsuario($a), self::delUsuario($b)) !== [];
    }
}

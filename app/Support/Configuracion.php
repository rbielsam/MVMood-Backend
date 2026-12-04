<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * Ajustes globales de la aplicación que se guardan en base de datos.
 */
final class Configuracion
{
    public const NIEVE = 'nieve';

    public static function nieve(): bool
    {
        return AppSetting::where('clave', self::NIEVE)->value('valor') === '1';
    }

    public static function guardarNieve(bool $activa): void
    {
        AppSetting::updateOrCreate(
            ['clave' => self::NIEVE],
            ['valor' => $activa ? '1' : '0']
        );
    }
}

<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['nickname', 'email', 'password', 'foto_perfil'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    /**
     * Zonas que puede ver una cuenta de demostración.
     *
     * @var array<int, string>
     */
    public const ZONAS = ['muro', 'comentarios', 'chat', 'perfil', 'notificaciones'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'banned_at' => 'datetime',
            'password' => 'hashed',
            'permisos' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->rol === 'admin';
    }

    public function isDemo(): bool
    {
        return $this->rol === 'demo';
    }

    /**
     * Indica si la cuenta puede realizar acciones de escritura.
     */
    public function puedeEscribir(): bool
    {
        return $this->permisosNormalizados()['escritura'];
    }

    /**
     * Indica si la cuenta puede ver una zona concreta.
     */
    public function puedeVerZona(string $zona): bool
    {
        return in_array($zona, $this->permisosNormalizados()['zonas'], true);
    }

    /**
     * Devuelve los permisos completos de la cuenta.
     *
     * @return array{escritura: bool, zonas: array<int, string>}
     */
    public function permisosNormalizados(): array
    {
        if (! $this->isDemo()) {
            return [
                'escritura' => true,
                'zonas' => self::ZONAS,
            ];
        }

        $permisos = is_array($this->permisos) ? $this->permisos : [];
        $zonas = is_array($permisos['zonas'] ?? null) ? $permisos['zonas'] : self::ZONAS;

        return [
            'escritura' => (bool) ($permisos['escritura'] ?? false),
            'zonas' => array_values(array_intersect(self::ZONAS, $zonas)),
        ];
    }

    public function isBanned(): bool
    {
        return ! is_null($this->banned_at);
    }

    public function publicaciones()
    {
        return $this->hasMany(Publicacion::class, 'user_id');
    }

    public function likes()
    {
        return $this->hasMany(Like::class, 'user_id');
    }

    public function comentarios()
    {
        return $this->hasMany(Comentario::class, 'user_id');
    }

    public function bloqueados()
    {
        return $this->hasMany(Bloqueo::class, 'bloqueador_id');
    }

    public function chats()
    {
        return $this->belongsToMany(Chat::class, 'chat_user')->withPivot('last_read_at');
    }

    public function comunidades()
    {
        return $this->hasMany(UserComunidad::class, 'user_id');
    }
}

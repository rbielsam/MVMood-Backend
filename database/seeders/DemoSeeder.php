<?php

namespace Database\Seeders;

use App\Models\Chat;
use App\Models\Comentario;
use App\Models\Like;
use App\Models\Mensaje;
use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use App\Support\LimpiezaChats;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $demo = $this->cuentaDemo();

        $this->limpiarChatsSinComunidad($demo);

        $usuarios = $this->usuariosFicticios();
        $publicaciones = $this->publicaciones($usuarios);

        $this->comentarios($publicaciones, $usuarios);
        $this->likes($publicaciones, $usuarios);
        $this->conversacion($demo, $usuarios['laia']);

        $this->command?->info('Comunidad demo preparada con contenido ficticio.');
    }

    private function cuentaDemo(): User
    {
        $email = config('demo.email', 'demo@mvmood.es');

        $demo = User::firstOrCreate(
            ['email' => $email],
            [
                'nickname' => 'demo',
                'password' => Str::random(40),
            ]
        );

        $atributos = [
            'rol' => 'demo',
            'email_verified_at' => $demo->email_verified_at ?? now(),
            'banned_at' => null,
        ];

        if (! is_array($demo->permisos)) {
            $atributos['permisos'] = [
                'escritura' => false,
                'zonas' => User::ZONAS,
            ];
        }

        $demo->forceFill($atributos)->save();

        UserComunidad::where('user_id', $demo->id)->delete();
        UserComunidad::create([
            'user_id' => $demo->id,
            'comunidad' => 'demo',
        ]);

        return $demo->refresh();
    }

    private function limpiarChatsSinComunidad(User $demo): void
    {
        $demo->chats()->with('usuarios')->get()->each(function (Chat $chat) {
            if (LimpiezaChats::debeBorrarse($chat)) {
                $chat->delete();
            }
        });
    }

    /**
     * @return array<string, User>
     */
    private function usuariosFicticios(): array
    {
        $definiciones = [
            'laia' => ['nickname' => 'laia_rovira', 'email' => 'laia.rovira@example.com'],
            'marc' => ['nickname' => 'marc_puig', 'email' => 'marc.puig@example.com'],
            'nuria' => ['nickname' => 'nuria_soler', 'email' => 'nuria.soler@example.com'],
            'jordi' => ['nickname' => 'jordi_vila', 'email' => 'jordi.vila@example.com'],
            'aina' => ['nickname' => 'aina_serra', 'email' => 'aina.serra@example.com'],
        ];

        $usuarios = [];

        foreach ($definiciones as $clave => $datos) {
            $usuario = User::firstOrCreate(
                ['email' => $datos['email']],
                [
                    'nickname' => $datos['nickname'],
                    'password' => Str::random(40),
                ]
            );

            $usuario->forceFill([
                'nickname' => $datos['nickname'],
                'rol' => 'user',
                'email_verified_at' => $usuario->email_verified_at ?? now(),
                'banned_at' => null,
            ])->save();

            UserComunidad::where('user_id', $usuario->id)
                ->where('comunidad', '!=', 'demo')
                ->delete();

            UserComunidad::firstOrCreate([
                'user_id' => $usuario->id,
                'comunidad' => 'demo',
            ]);

            $usuarios[$clave] = $usuario->refresh();
        }

        return $usuarios;
    }

    /**
     * @param  array<string, User>  $usuarios
     * @return array<int, Publicacion>
     */
    private function publicaciones(array $usuarios): array
    {
        $definiciones = [
            ['autor' => 'laia', 'dias' => 8, 'contenido' => '¡Bienvenidos a la comunidad demo de MVMood! Este espacio es ficticio y sirve para que podáis ver cómo funciona la aplicación: muro, comentarios, likes, chat y perfil.'],
            ['autor' => 'marc', 'dias' => 7, 'contenido' => 'Esta semana hemos estado preparando la presentación del proyecto final. ¿Alguien tiene consejos para explicar la parte técnica sin aburrir?'],
            ['autor' => 'nuria', 'dias' => 6, 'contenido' => 'He subido a la biblioteca los apuntes de la asignatura de diseño. Si alguien los necesita, que me escriba.'],
            ['autor' => 'jordi', 'dias' => 5, 'contenido' => 'Hoy hemos probado el nuevo horario de prácticas. A mí me viene mejor por la mañana, ¿y a vosotros?'],
            ['autor' => 'aina', 'dias' => 4, 'contenido' => 'Consejo rápido: para que una publicación se vea bien en el móvil, mejor textos cortos y una imagen que acompañe.'],
            ['autor' => 'laia', 'dias' => 3, 'contenido' => '¿Alguien se apunta a un grupo de estudio para los exámenes de la próxima semana? Podemos quedar en la sala 2.'],
            ['autor' => 'marc', 'dias' => 2, 'contenido' => 'Gracias por la acogida en la comunidad. Me gusta cómo ha quedado el muro con las pestañas de cada comunidad.'],
            ['autor' => 'nuria', 'dias' => 1, 'contenido' => 'Recordatorio: las notificaciones de MVMood están pensadas para avisar de la actividad importante. Podéis revisarlas desde el menú.'],
        ];

        $publicaciones = [];

        foreach ($definiciones as $indice => $datos) {
            $publicacion = Publicacion::firstOrCreate(
                [
                    'user_id' => $usuarios[$datos['autor']]->id,
                    'contenido' => $datos['contenido'],
                ],
                ['comunidad' => 'demo']
            );

            if ($publicacion->wasRecentlyCreated) {
                $this->fechar($publicacion, $datos['dias'], 10 + ($indice % 8));
            }

            $publicaciones[$indice] = $publicacion;
        }

        return $publicaciones;
    }

    /**
     * @param  array<int, Publicacion>  $publicaciones
     * @param  array<string, User>  $usuarios
     */
    private function comentarios(array $publicaciones, array $usuarios): void
    {
        $definiciones = [
            [0, 'marc', 7, '¡Buena idea! Así se ve mejor cómo funciona.'],
            [0, 'aina', 7, 'Me encanta el detalle de la comunidad demo.'],
            [1, 'laia', 6, 'Yo empezaría por el problema que resuelve y luego el stack.'],
            [1, 'jordi', 6, 'Y una demo en vivo siempre ayuda.'],
            [2, 'aina', 5, '¡Gracias! Justo los necesitaba.'],
            [3, 'nuria', 4, 'A mí también me va mejor por la mañana.'],
            [4, 'laia', 3, 'Muy útil, lo tendré en cuenta.'],
            [5, 'marc', 2, 'Cuenta conmigo.'],
            [6, 'aina', 1, 'A mí también me gusta.'],
            [7, 'jordi', 1, 'Gracias por el recordatorio.'],
        ];

        foreach ($definiciones as [$indicePublicacion, $autor, $dias, $contenido]) {
            $comentario = Comentario::firstOrCreate([
                'publicacion_id' => $publicaciones[$indicePublicacion]->id,
                'user_id' => $usuarios[$autor]->id,
                'contenido' => $contenido,
            ]);

            if ($comentario->wasRecentlyCreated) {
                $this->fechar($comentario, $dias, 12);
            }
        }
    }

    /**
     * @param  array<int, Publicacion>  $publicaciones
     * @param  array<string, User>  $usuarios
     */
    private function likes(array $publicaciones, array $usuarios): void
    {
        $definiciones = [
            [0, 'marc'], [0, 'nuria'], [0, 'jordi'], [0, 'aina'],
            [1, 'laia'], [1, 'nuria'], [1, 'aina'],
            [2, 'laia'], [2, 'marc'], [2, 'jordi'],
            [3, 'laia'], [3, 'marc'], [3, 'nuria'],
            [4, 'marc'], [4, 'nuria'], [4, 'jordi'],
            [5, 'marc'], [5, 'nuria'], [5, 'aina'],
            [6, 'laia'], [6, 'aina'],
            [7, 'laia'], [7, 'jordi'],
        ];

        foreach ($definiciones as [$indicePublicacion, $autor]) {
            Like::firstOrCreate([
                'user_id' => $usuarios[$autor]->id,
                'publicacion_id' => $publicaciones[$indicePublicacion]->id,
            ]);
        }
    }

    private function conversacion(User $demo, User $laia): void
    {
        $chat = Chat::whereHas('usuarios', fn ($query) => $query->where('user_id', $demo->id))
            ->whereHas('usuarios', fn ($query) => $query->where('user_id', $laia->id))
            ->first();

        if (! $chat) {
            $chat = Chat::create(['nombre' => null]);
            $chat->usuarios()->attach([$demo->id, $laia->id]);
            $this->fechar($chat, 2, 10);
        }

        $mensajes = [
            [$laia, '¡Hola! Bienvenido a la comunidad demo de MVMood.', 10],
            [$demo, 'Gracias. Estoy explorando la aplicación y tiene muy buena pinta.', 10],
            [$laia, 'Aquí tienes contenido de ejemplo para que veas el muro, los comentarios y el chat. No hay datos reales.', 10],
            [$demo, 'Perfecto. ¿Puedo escribir mensajes?', 11],
            [$laia, 'Depende de los permisos que tenga tu cuenta. Si es de solo lectura, verás el chat pero no podrás enviar. El administrador puede activarlo.', 11],
            [$demo, 'Entendido. Gracias por la explicación.', 11],
        ];

        foreach ($mensajes as [$emisor, $contenido, $hora]) {
            $mensaje = Mensaje::firstOrCreate([
                'chat_id' => $chat->id,
                'emisor_id' => $emisor->id,
                'contenido' => $contenido,
            ]);

            if ($mensaje->wasRecentlyCreated) {
                $fecha = now()->subDays(2)->setTime($hora, 0);
                $mensaje->forceFill([
                    'created_at' => $fecha,
                    'updated_at' => $fecha,
                ])->save();
            }
        }

        $chat->usuarios()->updateExistingPivot($demo->id, ['last_read_at' => now()]);
        $chat->usuarios()->updateExistingPivot($laia->id, ['last_read_at' => now()]);
    }

    private function fechar($modelo, int $dias, int $hora): void
    {
        $fecha = now()->subDays($dias)->setTime($hora, 0);

        $modelo->forceFill([
            'created_at' => $fecha,
            'updated_at' => $fecha,
        ])->save();
    }
}

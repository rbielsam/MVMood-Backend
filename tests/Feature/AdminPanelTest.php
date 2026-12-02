<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Comentario;
use App\Models\Like;
use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use App\Models\UserWhitelist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $nickname, array $comunidades = ['instituto'], string $rol = 'user'): User
    {
        $user = User::create([
            'nickname' => $nickname,
            'email' => $nickname.'@institutmvm.cat',
            'password' => 'password123',
        ]);

        $user->rol = $rol;
        $user->email_verified_at = now();
        $user->save();

        foreach ($comunidades as $comunidad) {
            UserComunidad::create([
                'user_id' => $user->id,
                'comunidad' => $comunidad,
            ]);
        }

        return $user->refresh();
    }

    private function crearChat(User $a, User $b): Chat
    {
        $chat = Chat::create(['id' => Str::uuid(), 'nombre' => null]);
        $chat->usuarios()->attach([$a->id, $b->id]);

        return $chat;
    }

    private function volverAlGuardWeb(): void
    {
        config(['auth.defaults.guard' => 'web']);
        $this->app['auth']->forgetGuards();
    }

    private function crearPublicacion(User $autor, string $comunidad = 'instituto'): Publicacion
    {
        return Publicacion::create([
            'user_id' => $autor->id,
            'contenido' => 'Publicación de prueba',
            'comunidad' => $comunidad,
        ]);
    }

    public function test_un_usuario_normal_no_puede_usar_el_panel(): void
    {
        $user = $this->crearUsuario('alumno');
        $publicacion = $this->crearPublicacion($user);

        Sanctum::actingAs($user);

        $this->getJson('/api/admin/usuarios')->assertForbidden();
        $this->getJson('/api/admin/whitelist')->assertForbidden();
        $this->deleteJson("/api/admin/publicaciones/{$publicacion->id}")->assertForbidden();
        $this->putJson("/api/admin/usuarios/{$user->id}/baneo", ['baneado' => true])->assertForbidden();
    }

    public function test_el_listado_pagina_y_devuelve_los_campos(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $this->crearUsuario('alumno', ['instituto']);

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/admin/usuarios');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'nickname', 'email', 'rol', 'comunidades', 'email_verified_at', 'banned_at'],
                ],
                'current_page',
                'last_page',
            ]);
    }

    public function test_busca_por_nickname_y_email(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $this->crearUsuario('alumno_uno', ['instituto']);
        $this->crearUsuario('otro', ['instituto']);

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/usuarios?buscar=alumno')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nickname', 'alumno_uno');

        $this->getJson('/api/admin/usuarios?buscar=otro@')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nickname', 'otro');
    }

    public function test_filtra_por_comunidad_y_por_baneo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $this->crearUsuario('daw1', ['daw']);
        $baneado = $this->crearUsuario('baneado', ['instituto']);
        $baneado->forceFill(['banned_at' => now()])->save();

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/usuarios?comunidad=daw')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nickname', 'daw1');

        $this->getJson('/api/admin/usuarios?baneado=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nickname', 'baneado');

        $sinBaneo = $this->getJson('/api/admin/usuarios?baneado=0')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertNull($sinBaneo->json('data.0.banned_at'));
    }

    public function test_asigna_dos_comunidades(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $profesor = $this->crearUsuario('profesor', ['instituto']);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$profesor->id}/comunidades", [
            'comunidades' => ['instituto', 'daw'],
        ])
            ->assertOk()
            ->assertJsonPath('usuario.comunidades', ['instituto', 'daw']);

        $this->assertEqualsCanonicalizing(
            ['instituto', 'daw'],
            UserComunidad::where('user_id', $profesor->id)->pluck('comunidad')->all()
        );
    }

    public function test_no_deja_sin_comunidades_a_un_user(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $alumno = $this->crearUsuario('alumno', ['instituto']);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$alumno->id}/comunidades", [
            'comunidades' => [],
        ])->assertUnprocessable();

        $this->assertDatabaseHas('user_comunidad', [
            'user_id' => $alumno->id,
            'comunidad' => 'instituto',
        ]);
    }

    public function test_chats_afectados_cuenta_el_chat_que_se_perderia(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $daw = $this->crearUsuario('daw1', ['daw']);
        $otroDaw = $this->crearUsuario('daw2', ['daw']);
        $this->crearChat($daw, $otroDaw);

        Sanctum::actingAs($admin);

        $this->getJson("/api/admin/usuarios/{$daw->id}/chats-afectados?comunidades[]=instituto")
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson("/api/admin/usuarios/{$daw->id}/chats-afectados?comunidades[]=daw")
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_quitar_una_comunidad_borra_el_chat_afectado_y_conserva_el_del_admin(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $profesor = $this->crearUsuario('profesor', ['instituto', 'daw']);
        $alumno = $this->crearUsuario('alumno', ['instituto']);

        $chatAlumno = $this->crearChat($profesor, $alumno);
        $chatAdmin = $this->crearChat($profesor, $admin);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$profesor->id}/comunidades", [
            'comunidades' => ['daw'],
        ])
            ->assertOk()
            ->assertJsonPath('chats_eliminados', 1);

        $this->assertDatabaseMissing('chats', ['id' => $chatAlumno->id]);
        $this->assertDatabaseHas('chats', ['id' => $chatAdmin->id]);
    }

    public function test_banear_revoca_tokens_y_bloquea_el_login(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $alumno = $this->crearUsuario('alumno', ['instituto']);
        $alumno->createToken('auth_token');

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$alumno->id}/baneo", ['baneado' => true])
            ->assertOk();

        $this->assertNotNull($alumno->fresh()->banned_at);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->volverAlGuardWeb();

        $this->postJson('/api/login', [
            'email' => $alumno->email,
            'password' => 'password123',
        ])->assertForbidden();

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$alumno->id}/baneo", ['baneado' => false])
            ->assertOk();

        $this->volverAlGuardWeb();

        $this->postJson('/api/login', [
            'email' => $alumno->email,
            'password' => 'password123',
        ])->assertOk();
    }

    public function test_el_admin_no_puede_banearse_ni_borrarse(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$admin->id}/baneo", ['baneado' => true])
            ->assertUnprocessable();

        $this->deleteJson("/api/admin/usuarios/{$admin->id}")
            ->assertUnprocessable();

        $this->assertNotNull(User::find($admin->id));
    }

    public function test_borrar_un_usuario_elimina_cuenta_contenido_chats_y_whitelist(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $alumno = $this->crearUsuario('alumno', ['instituto']);
        $companero = $this->crearUsuario('companero', ['instituto']);

        UserWhitelist::create(['email' => $alumno->email, 'comunidades' => ['instituto']]);

        $publicacion = $this->crearPublicacion($alumno);
        $comentario = Comentario::create([
            'user_id' => $alumno->id,
            'publicacion_id' => $publicacion->id,
            'contenido' => 'Comentario',
        ]);
        $like = Like::create([
            'user_id' => $alumno->id,
            'publicacion_id' => $publicacion->id,
        ]);
        $chat = $this->crearChat($alumno, $companero);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/usuarios/{$alumno->id}")->assertOk();

        $this->assertNull(User::find($alumno->id));
        $this->assertDatabaseMissing('publicacion', ['id' => $publicacion->id]);
        $this->assertDatabaseMissing('comentarios', ['uuid' => $comentario->uuid]);
        $this->assertDatabaseMissing('likes', ['id' => $like->id]);
        $this->assertDatabaseMissing('chats', ['id' => $chat->id]);
        $this->assertDatabaseMissing('user_comunidad', ['user_id' => $alumno->id]);
        $this->assertDatabaseMissing('user_whitelist', ['email' => $alumno->email]);
    }

    public function test_borrar_contenido_inexistente_devuelve_404(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $uuid = Str::uuid();

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/publicaciones/{$uuid}")->assertNotFound();
        $this->deleteJson("/api/admin/comentarios/{$uuid}")->assertNotFound();
    }

    public function test_borrar_una_publicacion_y_un_comentario(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $alumno = $this->crearUsuario('alumno', ['instituto']);
        $publicacion = $this->crearPublicacion($alumno);
        $comentario = Comentario::create([
            'user_id' => $alumno->id,
            'publicacion_id' => $publicacion->id,
            'contenido' => 'Comentario',
        ]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/comentarios/{$comentario->uuid}")->assertOk();
        $this->assertDatabaseMissing('comentarios', ['uuid' => $comentario->uuid]);

        $this->deleteJson("/api/admin/publicaciones/{$publicacion->id}")->assertOk();
        $this->assertDatabaseMissing('publicacion', ['id' => $publicacion->id]);
    }

    public function test_alta_en_whitelist_con_dos_comunidades_y_duplicado(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/whitelist', [
            'email' => 'externo@gmail.com',
            'comunidades' => ['instituto', 'daw'],
        ])
            ->assertCreated()
            ->assertJsonPath('correo.comunidades', ['instituto', 'daw']);

        $this->assertDatabaseHas('user_whitelist', ['email' => 'externo@gmail.com']);

        $this->postJson('/api/admin/whitelist', [
            'email' => 'externo@gmail.com',
            'comunidades' => ['daw'],
        ])->assertUnprocessable();

        $this->postJson('/api/admin/whitelist', [
            'email' => 'otro@gmail.com',
            'comunidades' => ['desconocida'],
        ])->assertUnprocessable();
    }

    public function test_borrar_una_entrada_de_whitelist(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $correo = UserWhitelist::create([
            'email' => 'externo@gmail.com',
            'comunidades' => ['daw'],
        ]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/admin/whitelist/{$correo->id}")->assertOk();

        $this->assertDatabaseMissing('user_whitelist', ['id' => $correo->id]);
    }

    public function test_crear_usuario_de_prueba(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'prueba',
            'email' => 'prueba@example.com',
            'password' => 'password123',
            'comunidades' => ['instituto', 'daw'],
        ])
            ->assertCreated()
            ->assertJsonPath('usuario.rol', 'user')
            ->assertJsonPath('usuario.comunidades', ['instituto', 'daw']);

        $creado = User::where('email', 'prueba@example.com')->first();

        $this->assertNotNull($creado->email_verified_at);

        $this->volverAlGuardWeb();

        $this->postJson('/api/login', [
            'email' => 'prueba@example.com',
            'password' => 'password123',
        ])->assertOk();

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'prueba2',
            'email' => 'prueba@example.com',
            'password' => 'password123',
            'comunidades' => ['instituto'],
        ])->assertUnprocessable();

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'prueba3',
            'email' => 'prueba3@example.com',
            'password' => 'corta',
            'comunidades' => ['instituto'],
        ])->assertUnprocessable();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComunidadesTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $nickname, array $comunidades = ['instituto'], string $rol = 'user'): User
    {
        $user = User::create([
            'nickname' => $nickname,
            'email' => $nickname.'@institutmvm.cat',
            'password' => 'password123',
        ]);

        if ($rol !== 'user') {
            $user->rol = $rol;
            $user->save();
        }

        foreach ($comunidades as $comunidad) {
            UserComunidad::create([
                'user_id' => $user->id,
                'comunidad' => $comunidad,
            ]);
        }

        return $user->refresh();
    }

    private function crearPublicacion(User $autor, string $comunidad, string $contenido = 'Publicación de prueba'): Publicacion
    {
        return Publicacion::create([
            'user_id' => $autor->id,
            'contenido' => $contenido,
            'comunidad' => $comunidad,
        ]);
    }

    private function crearChat(User $a, User $b): Chat
    {
        $chat = Chat::create(['id' => Str::uuid(), 'nombre' => null]);
        $chat->usuarios()->attach([$a->id, $b->id]);

        return $chat;
    }

    public function test_daw_solo_ve_el_muro_daw(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        $this->crearPublicacion($daw, 'daw', 'Publicación daw');
        $this->crearPublicacion($alumno, 'instituto', 'Publicación instituto');

        Sanctum::actingAs($daw);

        $response = $this->getJson('/api/home');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Publicación daw', $response->json('data.0.contenido'));
    }

    public function test_user_solo_ve_el_muro_instituto(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        $this->crearPublicacion($daw, 'daw', 'Publicación daw');
        $this->crearPublicacion($alumno, 'instituto', 'Publicación instituto');

        Sanctum::actingAs($alumno);

        $response = $this->getJson('/api/home');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Publicación instituto', $response->json('data.0.contenido'));
    }

    public function test_admin_ve_la_comunidad_que_pide(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        $this->crearPublicacion($daw, 'daw', 'Publicación daw');
        $this->crearPublicacion($alumno, 'instituto', 'Publicación instituto');

        Sanctum::actingAs($admin);

        $this->getJson('/api/home?comunidad=daw')
            ->assertOk()
            ->assertJsonPath('data.0.contenido', 'Publicación daw');

        $this->getJson('/api/home?comunidad=instituto')
            ->assertOk()
            ->assertJsonPath('data.0.contenido', 'Publicación instituto');
    }

    public function test_daw_no_puede_pedir_el_muro_del_instituto(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);

        Sanctum::actingAs($daw);

        $this->getJson('/api/home?comunidad=instituto')->assertForbidden();
    }

    public function test_daw_no_puede_leer_comentarios_de_otra_comunidad(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);
        $publicacion = $this->crearPublicacion($alumno, 'instituto');

        Sanctum::actingAs($daw);

        $this->getJson("/api/publicaciones/{$publicacion->id}/comentarios")->assertNotFound();
        $this->getJson("/api/publicaciones/{$publicacion->id}/likes")->assertNotFound();
    }

    public function test_daw_no_puede_comentar_ni_dar_like_en_otra_comunidad(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);
        $publicacion = $this->crearPublicacion($alumno, 'instituto');

        Sanctum::actingAs($daw);

        $this->postJson("/api/publicaciones/{$publicacion->id}/comentarios", [
            'contenido' => 'Comentario prohibido',
        ])->assertNotFound();

        $this->postJson("/api/publicaciones/{$publicacion->id}/like")->assertNotFound();

        $this->assertDatabaseCount('comentarios', 0);
        $this->assertDatabaseCount('likes', 0);
    }

    public function test_la_lista_de_usuarios_filtra_por_comunidad(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $otroDaw = $this->crearUsuario('daw2', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        Sanctum::actingAs($daw);

        $response = $this->getJson('/api/users?comunidad=daw');

        $response->assertOk();
        $this->assertCount(1, $response->json());
        $this->assertSame($otroDaw->id, $response->json('0.id'));
        $this->assertNotContains($alumno->id, array_column($response->json(), 'id'));
    }

    public function test_no_se_puede_iniciar_chat_entre_comunidades(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        Sanctum::actingAs($daw);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $alumno->id,
            'contenido' => 'Hola',
        ])->assertForbidden();

        $this->assertDatabaseCount('chats', 0);
    }

    public function test_el_admin_puede_iniciar_chat_con_un_daw_y_este_responde(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $daw = $this->crearUsuario('daw1', ['daw']);

        Sanctum::actingAs($admin);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $daw->id,
            'contenido' => 'Hola desde el admin',
        ])->assertCreated();

        $this->assertDatabaseCount('chats', 1);

        Sanctum::actingAs($daw);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $admin->id,
            'contenido' => 'Hola, gracias',
        ])->assertCreated();

        $this->assertDatabaseCount('chats', 1);
    }

    public function test_un_usuario_con_dos_comunidades_publica_en_cada_una(): void
    {
        $profesor = $this->crearUsuario('profesor', ['instituto', 'daw']);

        Sanctum::actingAs($profesor);

        $this->postJson('/api/create', [
            'contenido' => 'Publicación en instituto',
            'comunidad' => 'instituto',
        ])->assertCreated();

        $this->postJson('/api/create', [
            'contenido' => 'Publicación en daw',
            'comunidad' => 'daw',
        ])->assertCreated();

        $this->assertDatabaseHas('publicacion', [
            'contenido' => 'Publicación en instituto',
            'comunidad' => 'instituto',
        ]);

        $this->assertDatabaseHas('publicacion', [
            'contenido' => 'Publicación en daw',
            'comunidad' => 'daw',
        ]);
    }

    public function test_dry_run_informa_sin_borrar(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);
        $this->crearChat($daw, $alumno);

        $this->artisan('comunidades:limpiar-chats', ['--dry-run' => true])
            ->expectsOutputToContain('1 chat(s) se borrarían')
            ->assertSuccessful();

        $this->assertDatabaseCount('chats', 1);
    }

    public function test_la_limpieza_borra_chats_sin_comunidad_y_conserva_los_del_admin(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $daw = $this->crearUsuario('daw1', ['daw']);
        $alumno = $this->crearUsuario('alumno1', ['instituto']);

        $chatEntreComunidades = $this->crearChat($daw, $alumno);
        $chatConAdmin = $this->crearChat($admin, $daw);

        $this->artisan('comunidades:limpiar-chats')
            ->expectsOutputToContain('1 chat(s) borrados')
            ->assertSuccessful();

        $this->assertDatabaseMissing('chats', ['id' => $chatEntreComunidades->id]);
        $this->assertDatabaseHas('chats', ['id' => $chatConAdmin->id]);
    }

    public function test_el_historial_sigue_en_su_comunidad_al_quitar_una_comunidad(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $profesor = $this->crearUsuario('profesor', ['instituto', 'daw']);
        $publicacion = $this->crearPublicacion($profesor, 'daw', 'Historial daw');

        UserComunidad::where('user_id', $profesor->id)
            ->where('comunidad', 'daw')
            ->delete();

        $this->assertDatabaseHas('publicacion', [
            'id' => $publicacion->id,
            'comunidad' => 'daw',
        ]);

        Sanctum::actingAs($admin);

        $this->getJson('/api/home?comunidad=daw')
            ->assertOk()
            ->assertJsonPath('data.0.contenido', 'Historial daw');
    }

    public function test_login_y_perfil_devuelven_rol_y_comunidades(): void
    {
        $daw = $this->crearUsuario('daw1', ['daw', 'instituto']);
        $daw->forceFill(['email_verified_at' => now()])->save();

        $this->postJson('/api/login', [
            'email' => $daw->email,
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('user.rol', 'user')
            ->assertJsonPath('user.comunidades', ['instituto', 'daw']);

        Sanctum::actingAs($daw);

        $this->getJson('/api/perfil')
            ->assertOk()
            ->assertJsonPath('rol', 'user')
            ->assertJsonPath('comunidades', ['instituto', 'daw']);
    }
}

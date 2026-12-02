<?php

namespace Tests\Feature;

use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, string>  $comunidades
     * @param  array{escritura: bool, zonas: array<int, string>}|null  $permisos
     */
    private function crearUsuario(
        string $nickname,
        array $comunidades = ['instituto'],
        string $rol = 'user',
        ?array $permisos = null
    ): User {
        $user = User::create([
            'nickname' => $nickname,
            'email' => $nickname.'@institutmvm.cat',
            'password' => 'password123',
        ]);

        $atributos = [
            'rol' => $rol,
            'email_verified_at' => now(),
        ];

        if ($permisos !== null) {
            $atributos['permisos'] = $permisos;
        }

        $user->forceFill($atributos)->save();

        foreach ($comunidades as $comunidad) {
            UserComunidad::create([
                'user_id' => $user->id,
                'comunidad' => $comunidad,
            ]);
        }

        return $user->refresh();
    }

    /**
     * @return array{escritura: bool, zonas: array<int, string>}
     */
    private function permisosDemo(bool $escritura = false, array $zonas = User::ZONAS): array
    {
        return [
            'escritura' => $escritura,
            'zonas' => $zonas,
        ];
    }

    private function crearPublicacion(User $autor, string $comunidad = 'instituto'): Publicacion
    {
        return Publicacion::create([
            'user_id' => $autor->id,
            'contenido' => 'Publicación de prueba',
            'comunidad' => $comunidad,
        ]);
    }

    private function volverAlGuardWeb(): void
    {
        config(['auth.defaults.guard' => 'web']);
        $this->app['auth']->forgetGuards();
    }

    public function test_la_cuenta_demo_no_accede_al_panel(): void
    {
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo());

        Sanctum::actingAs($demo);

        $this->getJson('/api/admin/usuarios')->assertForbidden();
        $this->getJson('/api/admin/whitelist')->assertForbidden();
    }

    public function test_el_admin_crea_una_cuenta_demo_verificada(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'invitado',
            'email' => 'invitado@example.com',
            'password' => 'password123',
            'comunidades' => ['demo'],
            'rol' => 'demo',
            'escritura' => false,
            'zonas' => ['muro', 'perfil'],
        ])
            ->assertCreated()
            ->assertJsonPath('usuario.rol', 'demo')
            ->assertJsonPath('usuario.comunidades', ['demo'])
            ->assertJsonPath('usuario.permisos.escritura', false)
            ->assertJsonPath('usuario.permisos.zonas', ['muro', 'perfil']);

        $creado = User::where('email', 'invitado@example.com')->first();

        $this->assertSame('demo', $creado->rol);
        $this->assertNotNull($creado->email_verified_at);
    }

    public function test_la_cuenta_demo_puede_iniciar_sesion(): void
    {
        $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo(false, ['muro']));

        $this->postJson('/api/login', [
            'email' => 'demo@institutmvm.cat',
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('user.rol', 'demo')
            ->assertJsonPath('user.permisos.escritura', false)
            ->assertJsonPath('user.permisos.zonas', ['muro']);
    }

    public function test_la_demo_no_ve_las_zonas_desactivadas(): void
    {
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo(false, ['perfil']));

        Sanctum::actingAs($demo);

        $this->getJson('/api/home')->assertForbidden();
        $this->getJson('/api/chats')->assertForbidden();
        $this->getJson('/api/users')->assertForbidden();
        $this->getJson('/api/perfil')->assertOk();
    }

    public function test_la_demo_sin_escritura_no_puede_publicar_comentar_ni_dar_like(): void
    {
        $autor = $this->crearUsuario('autor');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo());
        $publicacion = $this->crearPublicacion($autor);

        Sanctum::actingAs($demo);

        $this->postJson('/api/create', [
            'contenido' => 'Hola',
            'comunidad' => 'instituto',
        ])->assertForbidden();

        $this->postJson("/api/publicaciones/{$publicacion->id}/comentarios", [
            'contenido' => 'Comentario',
        ])->assertForbidden();

        $this->postJson("/api/publicaciones/{$publicacion->id}/like")->assertForbidden();

        $this->postJson('/api/perfil', ['nickname' => 'otro'])->assertForbidden();
    }

    public function test_la_demo_con_escritura_puede_publicar_comentar_y_dar_like(): void
    {
        $autor = $this->crearUsuario('autor');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo(true));
        $publicacion = $this->crearPublicacion($autor);

        Sanctum::actingAs($demo);

        $this->postJson('/api/create', [
            'contenido' => 'Hola',
            'comunidad' => 'instituto',
        ])->assertCreated();

        $this->postJson("/api/publicaciones/{$publicacion->id}/comentarios", [
            'contenido' => 'Comentario',
        ])->assertCreated();

        $this->postJson("/api/publicaciones/{$publicacion->id}/like")->assertCreated();

        $this->postJson('/api/perfil', ['nickname' => 'demo_editado'])->assertOk();
    }

    public function test_la_demo_sin_escritura_no_usa_el_chat_ni_cambia_contrasena_ni_se_borra(): void
    {
        $companero = $this->crearUsuario('companero');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo(false));

        Sanctum::actingAs($demo);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $companero->id,
            'contenido' => 'Hola',
        ])->assertForbidden();

        $this->putJson('/api/perfil/password', [
            'password_antigua' => 'password123',
            'password_nueva' => 'password456',
            'password_nueva_confirmation' => 'password456',
        ])->assertForbidden();

        $this->deleteJson('/api/perfil/delete')->assertForbidden();

        $this->assertNotNull(User::find($demo->id));
    }

    public function test_la_demo_con_escritura_puede_enviar_mensajes_en_un_chat_existente(): void
    {
        $companero = $this->crearUsuario('companero');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo(true));

        Sanctum::actingAs($demo);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $companero->id,
            'contenido' => 'Hola',
        ])->assertCreated();
    }

    public function test_la_demo_no_aparece_en_la_lista_de_usuarios_y_no_se_puede_chatear_con_ella(): void
    {
        $alumno = $this->crearUsuario('alumno');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo());

        Sanctum::actingAs($alumno);

        $this->getJson('/api/users?comunidad=instituto')
            ->assertOk()
            ->assertJsonMissing(['id' => $demo->id]);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $demo->id,
            'contenido' => 'Hola',
        ])->assertForbidden();
    }

    public function test_el_admin_actualiza_los_permisos_de_una_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $demo = $this->crearUsuario('demo', ['instituto'], 'demo', $this->permisosDemo());
        $alumno = $this->crearUsuario('alumno');

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$demo->id}/permisos", [
            'escritura' => true,
            'zonas' => ['muro'],
        ])
            ->assertOk()
            ->assertJsonPath('usuario.permisos.escritura', true)
            ->assertJsonPath('usuario.permisos.zonas', ['muro']);

        $this->putJson("/api/admin/usuarios/{$alumno->id}/permisos", [
            'escritura' => true,
            'zonas' => ['muro'],
        ])->assertUnprocessable();
    }

    public function test_los_usuarios_normales_siguen_funcionando(): void
    {
        $alumno = $this->crearUsuario('alumno');

        Sanctum::actingAs($alumno);

        $this->getJson('/api/home')->assertOk();

        $this->postJson('/api/create', [
            'contenido' => 'Hola',
            'comunidad' => 'instituto',
        ])->assertCreated();
    }
}

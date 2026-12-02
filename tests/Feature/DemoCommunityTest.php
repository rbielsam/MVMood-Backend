<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\Comentario;
use App\Models\Like;
use App\Models\Mensaje;
use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use App\Support\Comunidades;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemoCommunityTest extends TestCase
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

    private function sembrarDemo(): User
    {
        config(['demo.email' => 'demo@mvmood.es']);

        $this->seed(DemoSeeder::class);

        return User::where('email', 'demo@mvmood.es')->firstOrFail();
    }

    public function test_el_catalogo_incluye_demo_y_la_whitelist_lo_excluye(): void
    {
        $this->assertContains('demo', Comunidades::catalogo());
        $this->assertNotContains('demo', Comunidades::asignablesWhitelist());
        $this->assertContains('instituto', Comunidades::asignablesWhitelist());
        $this->assertContains('daw', Comunidades::asignablesWhitelist());
    }

    public function test_el_admin_puede_crear_un_usuario_normal_en_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'invitado',
            'email' => 'invitado@example.com',
            'password' => 'password123',
            'comunidades' => ['demo'],
            'rol' => 'user',
        ])
            ->assertCreated()
            ->assertJsonPath('usuario.rol', 'user')
            ->assertJsonPath('usuario.comunidades', ['demo']);
    }

    public function test_el_admin_no_puede_crear_una_cuenta_demo_fuera_de_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/usuarios', [
            'nickname' => 'invitado',
            'email' => 'invitado@example.com',
            'password' => 'password123',
            'comunidades' => ['instituto'],
            'rol' => 'demo',
        ])->assertUnprocessable();
    }

    public function test_el_admin_puede_mover_un_usuario_normal_a_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $alumno = $this->crearUsuario('alumno', ['instituto']);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$alumno->id}/comunidades", [
            'comunidades' => ['demo'],
        ])
            ->assertOk()
            ->assertJsonPath('usuario.comunidades', ['demo']);
    }

    public function test_el_admin_no_puede_mover_una_cuenta_demo_fuera_de_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');
        $demo = $this->crearUsuario('demo', ['demo'], 'demo', [
            'escritura' => false,
            'zonas' => User::ZONAS,
        ]);

        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/usuarios/{$demo->id}/comunidades", [
            'comunidades' => ['instituto'],
        ])->assertUnprocessable();
    }

    public function test_la_whitelist_rechaza_demo(): void
    {
        $admin = $this->crearUsuario('admin', [], 'admin');

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/whitelist', [
            'email' => 'externo@example.com',
            'comunidades' => ['demo'],
        ])->assertUnprocessable();
    }

    public function test_el_seeder_crea_contenido_demo_idempotente(): void
    {
        $demo = $this->sembrarDemo();

        $this->assertSame('demo', $demo->rol);
        $this->assertSame(['demo'], Comunidades::delUsuario($demo));
        $this->assertFalse($demo->puedeEscribir());
        $this->assertSame(User::ZONAS, $demo->permisosNormalizados()['zonas']);

        $correosFicticios = User::where('email', 'like', '%@example.com')->pluck('id');
        $this->assertCount(5, $correosFicticios);

        $publicaciones = Publicacion::where('comunidad', 'demo')->count();
        $comentarios = Comentario::count();
        $likes = Like::count();
        $chats = Chat::count();
        $mensajes = Mensaje::count();

        $this->assertSame(8, $publicaciones);
        $this->assertSame(10, $comentarios);
        $this->assertSame(23, $likes);
        $this->assertSame(1, $chats);
        $this->assertSame(6, $mensajes);

        foreach ($correosFicticios as $id) {
            $usuario = User::find($id);
            $this->assertSame(['demo'], Comunidades::delUsuario($usuario));
        }

        $this->seed(DemoSeeder::class);

        $this->assertSame(5, User::where('email', 'like', '%@example.com')->count());
        $this->assertSame($publicaciones, Publicacion::where('comunidad', 'demo')->count());
        $this->assertSame($comentarios, Comentario::count());
        $this->assertSame($likes, Like::count());
        $this->assertSame($chats, Chat::count());
        $this->assertSame($mensajes, Mensaje::count());
    }

    public function test_la_cuenta_demo_solo_ve_el_muro_y_el_chat_demo(): void
    {
        $demo = $this->sembrarDemo();

        Sanctum::actingAs($demo);

        $response = $this->getJson('/api/home')->assertOk();
        $comunidades = collect($response->json('data'))->pluck('comunidad')->unique()->values()->all();
        $this->assertSame(['demo'], $comunidades);

        $this->getJson('/api/home?comunidad=instituto')->assertForbidden();

        $chats = $this->getJson('/api/chats')->assertOk()->json();
        $this->assertCount(1, $chats);
        $this->assertCount(2, $chats[0]['usuarios']);

        $usuarios = $this->getJson('/api/users?comunidad=demo')->assertOk()->json();
        $this->assertCount(5, $usuarios);
        $this->assertNotContains($demo->id, array_column($usuarios, 'id'));
    }

    public function test_la_demo_sin_escritura_no_publica(): void
    {
        $demo = $this->sembrarDemo();

        Sanctum::actingAs($demo);

        $this->postJson('/api/create', [
            'contenido' => 'Publicación de prueba',
            'comunidad' => 'demo',
        ])->assertForbidden();
    }

    public function test_la_demo_con_escritura_publica_en_demo(): void
    {
        $demo = $this->sembrarDemo();
        $demo->forceFill([
            'permisos' => [
                'escritura' => true,
                'zonas' => User::ZONAS,
            ],
        ])->save();

        Sanctum::actingAs($demo->fresh());

        $this->postJson('/api/create', [
            'contenido' => 'Publicación de prueba',
            'comunidad' => 'demo',
        ])
            ->assertCreated()
            ->assertJsonPath('publicacion.comunidad', 'demo');
    }

    public function test_la_demo_con_escritura_puede_responder_en_el_chat_ficticio(): void
    {
        $demo = $this->sembrarDemo();
        $demo->forceFill([
            'permisos' => [
                'escritura' => true,
                'zonas' => User::ZONAS,
            ],
        ])->save();

        $demo = $demo->fresh();

        $chat = Chat::with('usuarios')->firstOrFail();
        $receptor = $chat->usuarios->first(fn (User $usuario) => (string) $usuario->id !== (string) $demo->id);

        Sanctum::actingAs($demo);

        $this->postJson('/api/chats/enviar', [
            'receptor_id' => $receptor->id,
            'contenido' => 'Mensaje de prueba',
        ])->assertCreated();
    }

    public function test_la_demo_sigue_sin_poder_cambiar_contrasena_ni_borrarse(): void
    {
        $demo = $this->sembrarDemo();

        Sanctum::actingAs($demo);

        $this->putJson('/api/perfil/password', [
            'password_antigua' => 'password123',
            'password_nueva' => 'password456',
            'password_nueva_confirmation' => 'password456',
        ])->assertForbidden();

        $this->deleteJson('/api/perfil/delete')->assertForbidden();

        $this->assertNotNull(User::find($demo->id));
    }

    public function test_un_usuario_normal_no_ve_el_contenido_demo(): void
    {
        $this->sembrarDemo();
        $alumno = $this->crearUsuario('alumno', ['instituto']);

        Sanctum::actingAs($alumno);

        $response = $this->getJson('/api/home')->assertOk();
        $comunidades = collect($response->json('data'))->pluck('comunidad')->unique()->values()->all();
        $this->assertSame([], $comunidades);
    }
}

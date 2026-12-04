<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AjustesNieveTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $nickname, string $rol = 'user'): User
    {
        $user = User::create([
            'nickname' => $nickname,
            'email' => $nickname.'@institutmvm.cat',
            'password' => 'password123',
        ]);

        $user->forceFill([
            'rol' => $rol,
            'email_verified_at' => now(),
        ])->save();

        return $user->refresh();
    }

    public function test_la_nieve_esta_desactivada_por_defecto(): void
    {
        $this->getJson('/api/configuracion')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['nieve' => false]);
    }

    public function test_el_admin_puede_consultar_y_cambiar_la_nieve(): void
    {
        $admin = $this->crearUsuario('admin', 'admin');

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/configuracion')
            ->assertOk()
            ->assertExactJson(['nieve' => false]);

        $this->putJson('/api/admin/configuracion', ['nieve' => true])
            ->assertOk()
            ->assertJsonPath('nieve', true);

        $this->assertDatabaseHas('app_settings', [
            'clave' => 'nieve',
            'valor' => '1',
        ]);

        $this->getJson('/api/configuracion')
            ->assertOk()
            ->assertExactJson(['nieve' => true]);

        $this->putJson('/api/admin/configuracion', ['nieve' => false])
            ->assertOk()
            ->assertJsonPath('nieve', false);

        $this->assertDatabaseHas('app_settings', [
            'clave' => 'nieve',
            'valor' => '0',
        ]);

        $this->getJson('/api/configuracion')
            ->assertOk()
            ->assertExactJson(['nieve' => false]);
    }

    public function test_un_usuario_normal_no_puede_consultar_ni_cambiar_la_nieve(): void
    {
        $usuario = $this->crearUsuario('alumno');

        Sanctum::actingAs($usuario);

        $this->getJson('/api/admin/configuracion')->assertForbidden();
        $this->putJson('/api/admin/configuracion', ['nieve' => true])->assertForbidden();
    }

    public function test_el_endpoint_de_administracion_requiere_sesion(): void
    {
        $this->getJson('/api/admin/configuracion')->assertUnauthorized();
        $this->putJson('/api/admin/configuracion', ['nieve' => true])->assertUnauthorized();
    }

    public function test_la_nieve_debe_ser_booleana(): void
    {
        $admin = $this->crearUsuario('admin', 'admin');

        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/configuracion', ['nieve' => 'si'])->assertUnprocessable();
        $this->putJson('/api/admin/configuracion', [])->assertUnprocessable();

        $this->assertDatabaseMissing('app_settings', ['clave' => 'nieve']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserWhitelist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserWhitelistRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registro_con_dominio_institucional_crea_rol_user(): void
    {
        $response = $this->postJson('/api/register', [
            'nickname' => 'alumno',
            'email' => 'alumno@institutmvm.cat',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201);

        $user = User::where('email', 'alumno@institutmvm.cat')->first();
        $this->assertSame('user', $user->rol);
        $this->assertSame('instituto', $user->comunidades()->value('comunidad'));
    }

    public function test_registro_con_email_de_whitelist_crea_comunidad_daw_y_marca_used_at(): void
    {
        UserWhitelist::create(['email' => 'daw@gmail.com', 'comunidades' => ['daw']]);

        $response = $this->postJson('/api/register', [
            'nickname' => 'alumno_daw',
            'email' => 'daw@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201);

        $user = User::where('email', 'daw@gmail.com')->first();
        $this->assertSame('user', $user->rol);
        $this->assertSame('daw', $user->comunidades()->value('comunidad'));
        $this->assertNull($user->email_verified_at);
        $this->assertNotNull(UserWhitelist::where('email', 'daw@gmail.com')->first()->used_at);
    }

    public function test_registro_con_whitelist_de_dos_comunidades_crea_las_dos(): void
    {
        UserWhitelist::create(['email' => 'dos@gmail.com', 'comunidades' => ['instituto', 'daw']]);

        $response = $this->postJson('/api/register', [
            'nickname' => 'dos_comunidades',
            'email' => 'dos@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201);

        $user = User::where('email', 'dos@gmail.com')->first();

        $this->assertEqualsCanonicalizing(
            ['instituto', 'daw'],
            $user->comunidades()->pluck('comunidad')->all()
        );
    }

    public function test_registro_con_email_no_autorizado_devuelve_el_mismo_error(): void
    {
        $response = $this->postJson('/api/register', [
            'nickname' => 'ajeno',
            'email' => 'ajeno@gmail.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.email.0', 'El email debe acabar con "@institutmvm.cat"');
        $this->assertDatabaseMissing('users', ['email' => 'ajeno@gmail.com']);
    }

    public function test_borrar_cuenta_de_whitelist_elimina_tambien_la_excepcion(): void
    {
        UserWhitelist::create(['email' => 'daw@gmail.com', 'comunidades' => ['daw']]);

        $user = User::create([
            'nickname' => 'alumno_daw',
            'email' => 'daw@gmail.com',
            'password' => 'password123',
        ]);

        Sanctum::actingAs($user);

        $this->deleteJson('/api/perfil/delete')->assertStatus(200);

        $this->assertNull(User::find($user->id));
        $this->assertDatabaseMissing('user_whitelist', ['email' => 'daw@gmail.com']);
    }

    public function test_borrar_cuenta_de_dominio_no_toca_la_whitelist(): void
    {
        UserWhitelist::create(['email' => 'otro@gmail.com', 'comunidades' => ['daw']]);

        $user = User::create([
            'nickname' => 'alumno',
            'email' => 'alumno2@institutmvm.cat',
            'password' => 'password123',
        ]);

        Sanctum::actingAs($user);

        $this->deleteJson('/api/perfil/delete')->assertStatus(200);

        $this->assertNull(User::find($user->id));
        $this->assertDatabaseHas('user_whitelist', ['email' => 'otro@gmail.com']);
    }
}

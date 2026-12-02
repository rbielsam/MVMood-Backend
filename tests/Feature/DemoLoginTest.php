<?php

namespace Tests\Feature;

use App\Models\Publicacion;
use App\Models\User;
use App\Models\UserComunidad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function crearDemo(array $atributos = []): User
    {
        $user = User::create([
            'nickname' => 'demo',
            'email' => 'demo@mvmood.es',
            'password' => 'password123',
        ]);

        $user->forceFill(array_merge([
            'rol' => 'demo',
            'email_verified_at' => now(),
            'permisos' => [
                'escritura' => false,
                'zonas' => User::ZONAS,
            ],
        ], $atributos))->save();

        UserComunidad::create([
            'user_id' => $user->id,
            'comunidad' => 'demo',
        ]);

        return $user->refresh();
    }

    private function habilitarDemo(string $email = 'demo@mvmood.es'): void
    {
        config([
            'demo.enabled' => true,
            'demo.email' => $email,
            'demo.token_hours' => 8,
        ]);
    }

    public function test_la_demo_deshabilitada_no_emite_token(): void
    {
        $demo = $this->crearDemo();
        config(['demo.enabled' => false]);

        $this->postJson('/api/demo/login')->assertForbidden();

        $this->assertSame(0, $demo->tokens()->count());
    }

    public function test_la_demo_habilitada_emite_un_token_con_caducidad(): void
    {
        $demo = $this->crearDemo();
        $this->habilitarDemo();

        $this->postJson('/api/demo/login')
            ->assertOk()
            ->assertJsonPath('user.rol', 'demo')
            ->assertJsonPath('user.comunidades', ['demo'])
            ->assertJsonPath('user.permisos.escritura', false)
            ->assertJsonStructure(['token', 'token_type', 'user']);

        $token = $demo->tokens()->first();

        $this->assertNotNull($token);
        $this->assertNotNull($token->expires_at);
        $this->assertEqualsWithDelta(
            now()->addHours(8)->timestamp,
            $token->expires_at->timestamp,
            5
        );
    }

    public function test_la_demo_no_emite_token_para_una_cuenta_que_no_es_demo(): void
    {
        $normal = User::create([
            'nickname' => 'normal',
            'email' => 'normal@mvmood.es',
            'password' => 'password123',
        ]);
        $normal->forceFill(['email_verified_at' => now()])->save();

        $this->habilitarDemo('normal@mvmood.es');

        $this->postJson('/api/demo/login')->assertForbidden();
    }

    public function test_la_demo_no_emite_token_para_una_cuenta_baneada(): void
    {
        $this->crearDemo(['banned_at' => now()]);
        $this->habilitarDemo();

        $this->postJson('/api/demo/login')->assertForbidden();
    }

    public function test_la_demo_no_emite_token_para_una_cuenta_sin_verificar(): void
    {
        $this->crearDemo(['email_verified_at' => null]);
        $this->habilitarDemo();

        $this->postJson('/api/demo/login')->assertForbidden();
    }

    public function test_el_token_de_la_demo_permite_leer_el_muro_demo(): void
    {
        $demo = $this->crearDemo();
        $this->habilitarDemo();

        $publicacion = Publicacion::create([
            'user_id' => $demo->id,
            'contenido' => 'Publicación de la demo',
            'comunidad' => 'demo',
        ]);

        $token = $this->postJson('/api/demo/login')->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/home')
            ->assertOk()
            ->assertJsonPath('data.0.id', $publicacion->id);
    }

    public function test_el_endpoint_limita_los_intentos(): void
    {
        $this->crearDemo();
        $this->habilitarDemo();

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/demo/login')->assertOk();
        }

        $this->postJson('/api/demo/login')->assertStatus(429);
    }

    public function test_un_token_caducado_no_da_acceso(): void
    {
        $demo = $this->crearDemo();

        $token = $demo->createToken('demo', ['*'], now()->subMinute())->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/home')
            ->assertUnauthorized();
    }
}

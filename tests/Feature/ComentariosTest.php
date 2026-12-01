<?php

namespace Tests\Feature;

use App\Models\Comentario;
use App\Models\Publicacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComentariosTest extends TestCase
{
    use RefreshDatabase;

    private function crearUsuario(string $nickname, string $rol = 'user'): User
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

        return $user;
    }

    private function crearComentario(User $autor, string $contenido = 'Un comentario de prueba'): Comentario
    {
        $publicacion = Publicacion::create([
            'user_id' => $autor->id,
            'contenido' => 'Publicación de prueba',
            'comunidad' => 'instituto',
        ]);

        return Comentario::create([
            'publicacion_id' => $publicacion->id,
            'user_id' => $autor->id,
            'contenido' => $contenido,
        ]);
    }

    public function test_autor_elimina_su_comentario(): void
    {
        $autor = $this->crearUsuario('autor');
        $comentario = $this->crearComentario($autor);

        Sanctum::actingAs($autor);

        $response = $this->deleteJson("/api/comentarios/{$comentario->uuid}");

        $response->assertOk()
            ->assertJsonPath('message', 'El comentario se ha eliminado correctamente');

        $this->assertDatabaseMissing('comentarios', ['uuid' => $comentario->uuid]);
    }

    public function test_administrador_elimina_comentario_ajeno(): void
    {
        $autor = $this->crearUsuario('autor');
        $admin = $this->crearUsuario('admin', 'admin');
        $comentario = $this->crearComentario($autor);

        Sanctum::actingAs($admin);

        $response = $this->deleteJson("/api/comentarios/{$comentario->uuid}");

        $response->assertOk()
            ->assertJsonPath('message', 'El comentario se ha eliminado correctamente');

        $this->assertDatabaseMissing('comentarios', ['uuid' => $comentario->uuid]);
    }

    public function test_otro_usuario_no_elimina_comentario_ajeno(): void
    {
        $autor = $this->crearUsuario('autor');
        $otro = $this->crearUsuario('otro');
        $comentario = $this->crearComentario($autor);

        Sanctum::actingAs($otro);

        $response = $this->deleteJson("/api/comentarios/{$comentario->uuid}");

        $response->assertForbidden()
            ->assertJsonPath('message', 'No puedes eliminar un comentario que no es tuyo');

        $this->assertDatabaseHas('comentarios', ['uuid' => $comentario->uuid]);
    }

    public function test_administrador_no_puede_crear_comentario(): void
    {
        $autor = $this->crearUsuario('autor');
        $admin = $this->crearUsuario('admin', 'admin');
        $publicacion = Publicacion::create([
            'user_id' => $autor->id,
            'contenido' => 'Publicación de prueba',
            'comunidad' => 'instituto',
        ]);

        Sanctum::actingAs($admin);

        $response = $this->postJson("/api/publicaciones/{$publicacion->id}/comentarios", [
            'contenido' => 'Intento de comentario del administrador',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('message', 'El admin no puede crear un comentario');

        $this->assertDatabaseCount('comentarios', 0);
    }

    public function test_comentario_inexistente_devuelve_404(): void
    {
        $user = $this->crearUsuario('alumno');

        Sanctum::actingAs($user);

        $this->deleteJson('/api/comentarios/'.Str::uuid())
            ->assertNotFound();
    }
}

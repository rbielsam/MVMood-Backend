<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserComunidad;
use App\Support\BorrarUsuario;
use App\Support\Comunidades;
use App\Support\LimpiezaChats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UsuarioAdminController extends Controller
{
    public function index(Request $request)
    {
        $consulta = User::query()->with('comunidades');

        if ($buscar = $request->query('buscar')) {
            $consulta->where(function ($query) use ($buscar) {
                $query->where('nickname', 'like', "%{$buscar}%")
                    ->orWhere('email', 'like', "%{$buscar}%");
            });
        }

        if ($comunidad = $request->query('comunidad')) {
            $consulta->whereHas('comunidades', fn ($query) => $query->where('comunidad', $comunidad));
        }

        $baneado = $request->query('baneado');

        if ($baneado !== null && $baneado !== '') {
            $baneado === '1'
                ? $consulta->whereNotNull('banned_at')
                : $consulta->whereNull('banned_at');
        }

        $usuarios = $consulta->orderBy('nickname')->paginate(15)->withQueryString();

        $usuarios->getCollection()->transform(fn (User $user) => $this->datos($user));

        return response()->json($usuarios);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nickname' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'comunidades' => 'required|array|min:1',
            'comunidades.*' => Rule::in(Comunidades::catalogo()),
            'rol' => 'sometimes|in:user,demo',
            'escritura' => 'sometimes|boolean',
            'zonas' => 'sometimes|array',
            'zonas.*' => Rule::in(User::ZONAS),
        ], [
            'nickname.required' => 'El nombre de usuario es obligatorio',
            'email.required' => 'El email es obligatorio',
            'email.email' => 'El email debe ser válido',
            'email.unique' => 'Ya hay una cuenta con este email',
            'password.required' => 'La contraseña es obligatoria',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres',
            'comunidades.required' => 'Elige al menos una comunidad',
            'comunidades.min' => 'Elige al menos una comunidad',
            'comunidades.*.in' => 'Alguna comunidad no es válida',
            'rol.in' => 'El tipo de cuenta no es válido',
            'zonas.*.in' => 'Alguna zona no es válida',
        ]);

        $rol = $validated['rol'] ?? 'user';
        $comunidades = array_values(array_unique($validated['comunidades']));

        if ($rol === 'demo' && $comunidades !== ['demo']) {
            throw ValidationException::withMessages([
                'comunidades' => 'Una cuenta demo solo puede pertenecer a la comunidad demo',
            ]);
        }

        $user = User::create([
            'nickname' => $validated['nickname'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $atributos = [
            'rol' => $rol,
            'email_verified_at' => now(),
        ];

        if ($rol === 'demo') {
            $zonas = $validated['zonas'] ?? User::ZONAS;

            $atributos['permisos'] = [
                'escritura' => (bool) ($validated['escritura'] ?? false),
                'zonas' => array_values(array_intersect(User::ZONAS, $zonas)),
            ];
        }

        $user->forceFill($atributos)->save();

        foreach ($comunidades as $comunidad) {
            UserComunidad::create([
                'user_id' => $user->id,
                'comunidad' => $comunidad,
            ]);
        }

        Log::warning("Usuario {$user->id} creado por admin {$request->user()->id}");

        return response()->json([
            'message' => 'Usuario creado correctamente',
            'usuario' => $this->datos($user->fresh('comunidades')),
        ], 201);
    }

    public function chatsAfectados(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $validated = $request->validate([
            'comunidades' => 'present|array',
            'comunidades.*' => Rule::in(Comunidades::catalogo()),
        ]);

        if ($user->isAdmin()) {
            return response()->json(['total' => 0]);
        }

        return response()->json([
            'total' => LimpiezaChats::afectadosPor($user, $validated['comunidades'])->count(),
        ]);
    }

    public function comunidades(Request $request, $id)
    {
        $user = User::with('comunidades')->findOrFail($id);

        if ($user->isAdmin()) {
            return response()->json([
                'message' => 'Las comunidades del administrador no se editan',
            ], 422);
        }

        $validated = $request->validate([
            'comunidades' => 'required|array|min:1',
            'comunidades.*' => Rule::in(Comunidades::catalogo()),
        ], [
            'comunidades.required' => 'Elige al menos una comunidad',
            'comunidades.min' => 'Elige al menos una comunidad',
            'comunidades.*.in' => 'Alguna comunidad no es válida',
        ]);

        $comunidades = array_values(array_unique($validated['comunidades']));

        if ($user->isDemo() && $comunidades !== ['demo']) {
            return response()->json([
                'message' => 'Una cuenta demo solo puede pertenecer a la comunidad demo',
            ], 422);
        }

        $afectados = LimpiezaChats::afectadosPor($user, $comunidades);

        DB::transaction(function () use ($user, $comunidades, $afectados) {
            UserComunidad::where('user_id', $user->id)->delete();

            foreach ($comunidades as $comunidad) {
                UserComunidad::create([
                    'user_id' => $user->id,
                    'comunidad' => $comunidad,
                ]);
            }

            foreach ($afectados as $chat) {
                $chat->delete();
            }
        });

        return response()->json([
            'message' => 'Comunidades actualizadas',
            'usuario' => $this->datos($user->fresh('comunidades')),
            'chats_eliminados' => $afectados->count(),
        ]);
    }

    public function permisos(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if (! $user->isDemo()) {
            return response()->json([
                'message' => 'Solo las cuentas de demostración tienen permisos configurables',
            ], 422);
        }

        $validated = $request->validate([
            'escritura' => 'required|boolean',
            'zonas' => 'required|array',
            'zonas.*' => Rule::in(User::ZONAS),
        ], [
            'zonas.required' => 'Elige las zonas visibles',
            'zonas.*.in' => 'Alguna zona no es válida',
        ]);

        $user->forceFill([
            'permisos' => [
                'escritura' => (bool) $validated['escritura'],
                'zonas' => array_values(array_intersect(User::ZONAS, $validated['zonas'])),
            ],
        ])->save();

        Log::warning("Permisos de la cuenta demo {$user->id} actualizados por admin {$request->user()->id}");

        return response()->json([
            'message' => 'Permisos actualizados',
            'usuario' => $this->datos($user->fresh('comunidades')),
        ]);
    }

    public function baneo(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json([
                'message' => 'No puedes banear tu propia cuenta',
            ], 422);
        }

        $validated = $request->validate([
            'baneado' => 'required|boolean',
        ]);

        if ($validated['baneado']) {
            $user->forceFill(['banned_at' => now()])->save();
            $user->tokens()->delete();
        } else {
            $user->forceFill(['banned_at' => null])->save();
        }

        return response()->json([
            'message' => $validated['baneado'] ? 'Usuario baneado' : 'Usuario desbaneado',
            'usuario' => $this->datos($user->fresh('comunidades')),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === $request->user()->id) {
            return response()->json([
                'message' => 'No puedes eliminar tu propia cuenta desde el panel',
            ], 422);
        }

        BorrarUsuario::ejecutar($user);

        return response()->json([
            'message' => 'Usuario eliminado',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function datos(User $user): array
    {
        return [
            'id' => $user->id,
            'nickname' => $user->nickname,
            'email' => $user->email,
            'rol' => $user->rol,
            'comunidades' => $this->comunidadesDe($user),
            'permisos' => $user->permisosNormalizados(),
            'email_verified_at' => $user->email_verified_at,
            'banned_at' => $user->banned_at,
            'created_at' => $user->created_at,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function comunidadesDe(User $user): array
    {
        if ($user->isAdmin()) {
            return Comunidades::catalogo();
        }

        $propias = $user->comunidades->pluck('comunidad')->all();

        return array_values(array_filter(
            Comunidades::catalogo(),
            fn ($comunidad) => in_array($comunidad, $propias, true)
        ));
    }
}

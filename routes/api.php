<?php

use App\Http\Controllers\Api\Admin\ConfiguracionAdminController;
use App\Http\Controllers\Api\Admin\ContenidoAdminController;
use App\Http\Controllers\Api\Admin\UsuarioAdminController;
use App\Http\Controllers\Api\Admin\WhitelistAdminController;
use App\Http\Controllers\Api\Auth\DemoLoginController;
use App\Http\Controllers\Api\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\ResetPasswordController;
use App\Http\Controllers\Api\BloqueoController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\ComentarioController;
use App\Http\Controllers\Api\ConfiguracionController;
use App\Http\Controllers\Api\LikeController;
use App\Http\Controllers\Api\PublicacionesController;
use App\Http\Controllers\Api\UserController;
use App\Support\Comunidades;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Broadcast::routes(['middleware' => ['auth:sanctum']]);

Route::get('/user', function (Request $request) {
    $user = $request->user();

    return response()->json(array_merge($user->toArray(), [
        'comunidades' => Comunidades::delUsuario($user),
        'permisos' => $user->permisosNormalizados(),
    ]));
})->middleware('auth:sanctum');

Route::get('/configuracion', [ConfiguracionController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/email/verify/status', function (Request $request) {
        return response()->json([
            'verified' => $request->user()->hasVerifiedEmail(),
        ]);
    });

});

Route::post('/register', [RegisterController::class, 'register']);

Route::post('/login', [LoginController::class, 'login']);

Route::post('/demo/login', [DemoLoginController::class, 'login'])
    ->middleware('throttle:10,1');

Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])
    ->middleware('throttle:6,1');

Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:6,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout']);
});

Route::middleware(['auth:sanctum', 'zona:muro'])->group(function () {
    Route::get('/home', [PublicacionesController::class, 'index']);
    Route::get('/publicaciones/{uuid}/likes', [PublicacionesController::class, 'likes']);
});

Route::middleware(['auth:sanctum', 'zona:comentarios'])->group(function () {
    Route::get('/publicaciones/{uuid}/comentarios', [PublicacionesController::class, 'comentarios']);
});

Route::middleware(['auth:sanctum', 'escritura'])->group(function () {
    Route::post('/create', [PublicacionesController::class, 'store']);
    Route::put('/publicaciones/{uuid}', [PublicacionesController::class, 'update']);
    Route::delete('/publicaciones/{uuid}', [PublicacionesController::class, 'eliminar']);
    Route::post('/publicaciones/{uuid}/comentarios', [ComentarioController::class, 'store']);
    Route::delete('/comentarios/{uuid}', [ComentarioController::class, 'eliminar']);
    Route::post('/publicaciones/{uuid}/like', [LikeController::class, 'guardarLike']);
});

Route::middleware(['auth:sanctum', 'zona:chat'])->group(function () {
    Route::get('/chats', [ChatController::class, 'misChats']);
    Route::get('/chats/{chatId}/mensajes', [ChatController::class, 'mostrarMensajes']);
    Route::post('/chats/{chatId}/leer', [ChatController::class, 'marcarLeido']);
    Route::get('/users', [UserController::class, 'getUsers']);
});

Route::middleware(['auth:sanctum', 'zona:perfil'])->group(function () {
    Route::get('/perfil', [UserController::class, 'index']);
    Route::get('/usuarios/bloqueados', [BloqueoController::class, 'listaBloqueados']);
});

Route::middleware(['auth:sanctum', 'escritura'])->group(function () {
    Route::post('/perfil', [UserController::class, 'updatePerfil']);
    Route::post('/usuarios/{uuid}/bloquear', [BloqueoController::class, 'bloquear']);
    Route::post('/chats/enviar', [ChatController::class, 'enviar']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::put('/perfil/password', [UserController::class, 'changePassword']);
    Route::delete('/perfil/delete', [UserController::class, 'deleteUser']);
});

Route::middleware(['auth:sanctum', 'admin'])->prefix('admin')->group(function () {
    Route::get('/configuracion', [ConfiguracionAdminController::class, 'show']);
    Route::put('/configuracion', [ConfiguracionAdminController::class, 'update']);

    Route::get('/usuarios', [UsuarioAdminController::class, 'index']);
    Route::post('/usuarios', [UsuarioAdminController::class, 'store']);
    Route::put('/usuarios/{id}/comunidades', [UsuarioAdminController::class, 'comunidades']);
    Route::put('/usuarios/{id}/permisos', [UsuarioAdminController::class, 'permisos']);
    Route::get('/usuarios/{id}/chats-afectados', [UsuarioAdminController::class, 'chatsAfectados']);
    Route::put('/usuarios/{id}/baneo', [UsuarioAdminController::class, 'baneo']);
    Route::delete('/usuarios/{id}', [UsuarioAdminController::class, 'destroy']);

    Route::delete('/publicaciones/{uuid}', [ContenidoAdminController::class, 'destroyPublicacion']);
    Route::delete('/comentarios/{uuid}', [ContenidoAdminController::class, 'destroyComentario']);

    Route::get('/whitelist', [WhitelistAdminController::class, 'index']);
    Route::post('/whitelist', [WhitelistAdminController::class, 'store']);
    Route::delete('/whitelist/{id}', [WhitelistAdminController::class, 'destroy']);
});

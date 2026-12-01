<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Convierte el antiguo rol daw en una comunidad y asigna a cada
     * publicación la comunidad que tenía su autor en este momento.
     */
    public function up(): void
    {
        $usuariosDaw = DB::table('users')->where('rol', 'daw')->pluck('id');

        DB::table('users')->whereIn('id', $usuariosDaw)->update(['rol' => 'user']);

        foreach ($usuariosDaw as $userId) {
            DB::table('user_comunidad')->insert([
                'user_id' => $userId,
                'comunidad' => 'daw',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $usuariosSinComunidad = DB::table('users')
            ->where('rol', '!=', 'admin')
            ->whereNotIn('id', DB::table('user_comunidad')->select('user_id'))
            ->pluck('id');

        foreach ($usuariosSinComunidad as $userId) {
            DB::table('user_comunidad')->insert([
                'user_id' => $userId,
                'comunidad' => 'instituto',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->renameColumn('rol', 'comunidad');
        });

        DB::table('user_whitelist')->update(['comunidad' => 'daw']);

        $comunidadesPorUsuario = DB::table('user_comunidad')->get()->groupBy('user_id');

        foreach (DB::table('publicacion')->select('id', 'user_id')->get() as $publicacion) {
            $comunidades = $comunidadesPorUsuario->get($publicacion->user_id) ?? collect();

            $comunidad = $comunidades->contains('comunidad', 'instituto')
                ? 'instituto'
                : ($comunidades->first()->comunidad ?? 'instituto');

            DB::table('publicacion')
                ->where('id', $publicacion->id)
                ->update(['comunidad' => $comunidad]);
        }

        Schema::table('publicacion', function (Blueprint $table) {
            $table->string('comunidad')->nullable(false)->change();
        });
    }

    /**
     * Es una aproximación: el historial no se puede reconstruir.
     */
    public function down(): void
    {
        Schema::table('publicacion', function (Blueprint $table) {
            $table->string('comunidad')->nullable()->change();
        });

        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->renameColumn('comunidad', 'rol');
        });

        $soloDaw = DB::table('user_comunidad')
            ->select('user_id')
            ->where('comunidad', 'daw')
            ->whereNotIn('user_id', DB::table('user_comunidad')
                ->select('user_id')
                ->where('comunidad', '!=', 'daw'))
            ->pluck('user_id');

        DB::table('users')->whereIn('id', $soloDaw)->update(['rol' => 'daw']);
    }
};

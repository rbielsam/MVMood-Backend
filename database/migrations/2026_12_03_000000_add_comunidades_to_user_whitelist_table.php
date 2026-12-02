<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pasa la whitelist de una comunidad a una lista de comunidades.
     */
    public function up(): void
    {
        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->json('comunidades')->nullable()->after('email');
        });

        foreach (DB::table('user_whitelist')->get() as $fila) {
            DB::table('user_whitelist')->where('id', $fila->id)->update([
                'comunidades' => json_encode([$fila->comunidad ?: 'daw']),
            ]);
        }

        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->dropColumn('comunidad');
        });
    }

    public function down(): void
    {
        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->string('comunidad')->default('daw')->after('email');
        });

        foreach (DB::table('user_whitelist')->get() as $fila) {
            $comunidades = json_decode($fila->comunidades ?? '[]', true) ?: ['daw'];

            DB::table('user_whitelist')->where('id', $fila->id)->update([
                'comunidad' => $comunidades[0],
            ]);
        }

        Schema::table('user_whitelist', function (Blueprint $table) {
            $table->dropColumn('comunidades');
        });
    }
};

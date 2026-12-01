<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publicacion', function (Blueprint $table) {
            $table->string('comunidad')->nullable()->after('contenido');
            $table->index(['comunidad', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('publicacion', function (Blueprint $table) {
            $table->dropIndex(['comunidad', 'created_at']);
            $table->dropColumn('comunidad');
        });
    }
};

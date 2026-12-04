<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rips_envios', function (Blueprint $table) {
            $table->string('cuv', 96)->nullable()->unique();
            $table->timestamp('cuv_registrado_at')->nullable();
            $table->foreignId('cuv_registrado_por')->nullable()->constrained('users')->nullOnDelete();
        });

        // Los anulados se bloquean al exportar, pero nunca se incluyen en el JSON.
        DB::table('procedimientos')->where('estado', 'anulado')->whereNotNull('rips_envio_id')
            ->update(['rips_envio_id' => null]);
    }

    public function down(): void
    {
        Schema::table('rips_envios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cuv_registrado_por');
            $table->dropUnique(['cuv']);
            $table->dropColumn(['cuv', 'cuv_registrado_at']);
        });
    }
};

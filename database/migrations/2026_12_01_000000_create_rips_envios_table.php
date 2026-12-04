<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rips_consecutivos', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('ultimo')->default(0);
        });
        DB::table('rips_consecutivos')->insert(['id' => 1, 'ultimo' => 0]);

        Schema::create('rips_envios', function (Blueprint $table) {
            $table->id();
            $table->string('numero_factura', 20)->unique();
            $table->foreignId('sede_id')->constrained('sedes');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->timestamps();
        });

        Schema::table('procedimientos', function (Blueprint $table) {
            $table->foreignId('rips_envio_id')->nullable()->constrained('rips_envios');
        });
    }

    public function down(): void
    {
        Schema::table('procedimientos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rips_envio_id');
        });
        Schema::dropIfExists('rips_envios');
        Schema::dropIfExists('rips_consecutivos');
    }
};

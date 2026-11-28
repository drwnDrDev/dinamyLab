<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedimientos', function (Blueprint $table) {
            $table->unsignedBigInteger('prioridad_muestra')->default(0);
            $table->index(['sede_id', 'estado', 'deleted_at', 'prioridad_muestra', 'created_at', 'id'], 'procedimientos_cola_muestra_index');
        });
    }

    public function down(): void
    {
        Schema::table('procedimientos', function (Blueprint $table) {
            $table->dropIndex('procedimientos_cola_muestra_index');
            $table->dropColumn('prioridad_muestra');
        });
    }
};

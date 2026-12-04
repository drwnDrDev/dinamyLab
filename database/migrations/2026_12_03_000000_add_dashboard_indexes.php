<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedimientos', function (Blueprint $table) {
            $table->index(['deleted_at', 'sede_id', 'examen_id', 'estado'], 'procedimientos_dashboard_resumen_index');
            $table->index(['orden_id', 'deleted_at', 'sede_id'], 'procedimientos_dashboard_orden_index');
        });
        Schema::table('ordenes_medicas', function (Blueprint $table) {
            $table->index(['deleted_at', 'created_at', 'id'], 'ordenes_dashboard_recientes_index');
        });
    }

    public function down(): void
    {
        Schema::table('procedimientos', function (Blueprint $table) {
            $table->dropIndex('procedimientos_dashboard_resumen_index');
            $table->dropIndex('procedimientos_dashboard_orden_index');
        });
        Schema::table('ordenes_medicas', function (Blueprint $table) {
            $table->dropIndex('ordenes_dashboard_recientes_index');
        });
    }
};

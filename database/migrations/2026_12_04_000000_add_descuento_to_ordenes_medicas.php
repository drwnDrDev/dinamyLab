<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_medicas', function (Blueprint $table) {
            $table->decimal('descuento', 10, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_medicas', fn (Blueprint $table) => $table->dropColumn('descuento'));
    }
};

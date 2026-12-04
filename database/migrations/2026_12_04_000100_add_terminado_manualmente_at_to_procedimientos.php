<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procedimientos', fn (Blueprint $table) => $table->timestamp('terminado_manualmente_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('procedimientos', fn (Blueprint $table) => $table->dropColumn('terminado_manualmente_at'));
    }
};

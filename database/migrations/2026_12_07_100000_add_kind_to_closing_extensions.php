<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 'cierre' = extiende el cierre normal; 'tarifa' = cobra esa tarifa en un horario elegido.
        Schema::table('closing_extensions', function (Blueprint $table) {
            $table->string('kind', 20)->default('cierre');
        });
    }

    public function down(): void
    {
        Schema::table('closing_extensions', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

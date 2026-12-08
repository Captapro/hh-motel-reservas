<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            // Encendido (como siempre): recepción confirma el aseo antes de que el Playroom quede disponible.
            $table->boolean('aseo_needs_reception_confirm')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn('aseo_needs_reception_confirm');
        });
    }
};

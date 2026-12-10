<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            // Las estufas solo se usan en invierno: apagado, la pauta de la ronda no las pide.
            $table->boolean('inspect_heaters')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn('inspect_heaters');
        });
    }
};

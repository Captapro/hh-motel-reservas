<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Duración de cada imagen o video de la pantalla del TV. En un video,
     * vacío significa "hasta que termine".
     */
    public function up(): void
    {
        Schema::table('tv_screen_photos', function (Blueprint $table) {
            $table->unsignedSmallInteger('seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tv_screen_photos', function (Blueprint $table) {
            $table->dropColumn('seconds');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fotos propias de fondo para la pantalla del TV, subidas desde
     * Administración → Pantalla TV. Van reducidas y en la base de datos porque
     * el disco del servidor se borra en cada publicación.
     */
    public function up(): void
    {
        Schema::create('tv_screen_photos', function (Blueprint $table) {
            $table->id();
            $table->string('mime', 30);
            $table->longText('data');
            $table->unsignedInteger('position')->default(0);
            $table->foreignId('user_id')->nullable();
            $table->timestamps();
        });
        Schema::table('tv_screen_settings', function (Blueprint $table) {
            // Usar también las fotos de los Playrooms junto a las propias.
            $table->boolean('use_room_photos')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('tv_screen_settings', function (Blueprint $table) {
            $table->dropColumn('use_room_photos');
        });
        Schema::dropIfExists('tv_screen_photos');
    }
};

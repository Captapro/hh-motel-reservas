<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Nota y fotos que la mucama deja al terminar un aseo (las fotos viven en la base y se borran a los 30 días). */
    public function up(): void
    {
        Schema::table('room_cleanings', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });

        Schema::create('cleaning_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_cleaning_id')->constrained()->cascadeOnDelete();
            $table->string('mime', 30);
            $table->longText('data');
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cleaning_photos');
        Schema::table('room_cleanings', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};

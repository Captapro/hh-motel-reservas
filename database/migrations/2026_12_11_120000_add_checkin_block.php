<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bloqueo por check-in pendiente: un ingreso presencial ya creado que pasa
     * unos minutos sin check-in impide a recepción crear otra reserva o vender
     * hasta hacerlo. Solo cuentan las reservas creadas desde que se activa
     * (checkin_block_since). Un administrador puede liberar un caso con motivo.
     */
    public function up(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->boolean('checkin_block_enabled')->default(true);
            $table->unsignedSmallInteger('checkin_block_minutes')->default(5);
            $table->timestamp('checkin_block_since')->nullable();
        });
        DB::table('operational_settings')->update(['checkin_block_since' => now()]);

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('checkin_released_at')->nullable();
            $table->unsignedBigInteger('checkin_released_by')->nullable();
            $table->string('checkin_release_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['checkin_released_at', 'checkin_released_by', 'checkin_release_reason']);
        });
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn(['checkin_block_enabled', 'checkin_block_minutes', 'checkin_block_since']);
        });
    }
};

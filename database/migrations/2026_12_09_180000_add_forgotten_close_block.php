<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bloqueo por cierres olvidados: si una estadía pasó su hora de salida (más
     * la tolerancia) sin cerrarse, recepción no puede crear reservas, hacer
     * check-in ni registrar ventas sueltas hasta cerrarla. Un administrador
     * puede liberar un caso puntual dejando el motivo.
     */
    public function up(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->boolean('close_block_enabled')->default(true);
            $table->unsignedSmallInteger('close_block_tolerance_minutes')->default(15);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('close_released_at')->nullable();
            $table->unsignedBigInteger('close_released_by')->nullable();
            $table->string('close_release_reason', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['close_released_at', 'close_released_by', 'close_release_reason']);
        });
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn(['close_block_enabled', 'close_block_tolerance_minutes']);
        });
    }
};

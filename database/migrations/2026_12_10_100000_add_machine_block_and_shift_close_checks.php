<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cobros de la máquina sin registrar: pasado un margen bloquean a recepción
     * hasta asignarlos a una reserva o venta suelta. Solo cuentan los cobros
     * desde que se activa (machine_block_since): lo antiguo no bloquea.
     *
     * Entrega de turno: además de productos se cuenta el efectivo, y se guarda
     * el detalle de lo que no cuadró con la explicación del anfitrión.
     */
    public function up(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->boolean('machine_block_enabled')->default(true);
            $table->unsignedSmallInteger('machine_block_minutes')->default(10);
            $table->timestamp('machine_block_since')->nullable();
        });
        DB::table('operational_settings')->update(['machine_block_since' => now()]);

        Schema::create('machine_charge_releases', function (Blueprint $table) {
            $table->id();
            $table->string('mp_payment_id', 40)->unique();
            $table->integer('amount');
            $table->timestamp('charged_at')->nullable();
            $table->string('reason', 255);
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('shift_handovers', function (Blueprint $table) {
            $table->boolean('cash_counted')->default(false);
            $table->json('details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shift_handovers', function (Blueprint $table) {
            $table->dropColumn(['cash_counted', 'details']);
        });
        Schema::dropIfExists('machine_charge_releases');
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn(['machine_block_enabled', 'machine_block_minutes', 'machine_block_since']);
        });
    }
};

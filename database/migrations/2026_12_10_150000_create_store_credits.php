<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Saldo a favor: cuando un cliente cancela una reserva ya pagada, en vez de
     * devolverle el dinero se le entrega un código. Al usarlo, el pago original
     * se traslada a la reserva nueva (no se crea dinero nuevo), así que caja,
     * ventas y el cuadre con Mercado Pago siguen sumando lo mismo.
     */
    public function up(): void
    {
        Schema::create('store_credits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->unsignedInteger('balance');
            $table->timestamp('expires_at');
            $table->string('status', 20)->default('activo'); // activo | anulado
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('store_credit_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_credit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->string('channel', 20); // recepcion | web
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_credit_uses');
        Schema::dropIfExists('store_credits');
    }
};

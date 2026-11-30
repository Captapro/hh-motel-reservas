<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Venta suelta / mostrador: productos y packs que se venden sin reserva ni
     * Playroom (ej. alguien compra un gin en recepción a las 2 AM). Antes se
     * cargaba a la cuenta de un huésped porque no había otra forma (voucher 317,
     * 29-nov). El cobro va en la misma venta: un medio, un monto, su voucher y
     * su boleta. Va aparte de payments a propósito: allí todo supone que el
     * pago es de una reserva.
     */
    public function up(): void
    {
        Schema::create('counter_sales', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_token')->unique(); // un doble clic no crea dos ventas
            $table->string('status', 20)->default('vigente'); // vigente | anulada
            $table->string('buyer_name', 120)->nullable();
            $table->string('notes', 300)->nullable();
            $table->unsignedInteger('total'); // suma de los productos a precio de lista
            $table->unsignedInteger('amount'); // lo cobrado (es la venta)
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->string('voucher_number', 100)->nullable();
            $table->string('receipt_number', 100)->nullable();
            $table->timestamp('paid_at'); // hora real del cobro: con ella se cuenta en caja y ventas
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['status', 'paid_at']);
        });

        Schema::create('counter_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counter_sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('combo_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('amount');
            $table->json('components')->nullable(); // productos que descontó un pack: [{product_id, units}]
            $table->timestamp('stock_deducted_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counter_sale_items');
        Schema::dropIfExists('counter_sales');
    }
};

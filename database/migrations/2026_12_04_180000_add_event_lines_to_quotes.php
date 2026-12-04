<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Líneas libres (eventos, espacios, servicios). Una cotización sin Playrooms
        // guarda aquí su fecha y, al pagarse, queda como venta suelta.
        Schema::table('quotes', function (Blueprint $table) {
            $table->json('items')->nullable();
            $table->timestamp('event_at')->nullable();
            $table->unsignedInteger('event_minutes')->nullable();
            $table->unsignedBigInteger('counter_sale_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['items', 'event_at', 'event_minutes', 'counter_sale_id']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada vez que recepción muestra el cuadro de upsells (al crear la reserva o en el check-in),
     * una fila por upsell mostrado y si se aceptó: así se puede ver qué porcentaje lo acepta (30-nov).
     * Sin llaves foráneas: si se borra la reserva o el upsell, el conteo histórico queda.
     */
    public function up(): void
    {
        Schema::create('upsell_impressions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('booking_id')->nullable()->index();
            $table->unsignedBigInteger('upsell_offer_id')->index();
            $table->string('context', 20);
            $table->boolean('accepted')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upsell_impressions');
    }
};

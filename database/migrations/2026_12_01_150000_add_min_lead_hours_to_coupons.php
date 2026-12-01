<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Anticipación mínima: el cupón solo vale si la reserva se hace al menos
     * estas horas antes de la llegada (ej. convenio que exige reservar con 24 h).
     */
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_lead_hours')->nullable()->after('allowed_durations');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn('min_lead_hours'));
    }
};

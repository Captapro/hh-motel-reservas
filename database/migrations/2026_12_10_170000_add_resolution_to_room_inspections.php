<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Marcar como corregido»: la falla de una inspección queda registrada (historial), pero deja
 * de ser alerta cuando alguien de recepción o una mucama la da por corregida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_inspections', function (Blueprint $table) {
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolved_by', 100)->nullable();
            $table->text('resolved_note')->nullable();
            $table->unsignedBigInteger('resolved_user_id')->nullable();
            $table->unsignedBigInteger('resolved_staff_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('room_inspections', function (Blueprint $table) {
            $table->dropColumn(['resolved_at', 'resolved_by', 'resolved_note', 'resolved_user_id', 'resolved_staff_id']);
        });
    }
};

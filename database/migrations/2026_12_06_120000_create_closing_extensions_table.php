<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extensión puntual del cierre de una tarifa (feriados, fines de semana largos).
        Schema::create('closing_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rate_rule_id')->constrained()->cascadeOnDelete();
            $table->timestamp('from_at');
            $table->timestamp('until_at');
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['from_at', 'until_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closing_extensions');
    }
};

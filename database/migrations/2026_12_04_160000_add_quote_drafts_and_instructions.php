<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->text('instructions')->nullable();
        });
        // Borrador: lo que se va armando antes de crear la cotización. No retiene Playrooms.
        Schema::create('quote_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_drafts');
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn('instructions');
        });
    }
};

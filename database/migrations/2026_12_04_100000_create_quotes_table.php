<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una cotización es un grupo de reservas retenidas que se paga con un solo link.
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable()->unique();
            $table->string('token', 64)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('annulled_at')->nullable();
            $table->timestamps();
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('quote_id')->nullable()->constrained()->nullOnDelete();
            $table->index('quote_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['quote_id']);
            $table->dropConstrainedForeignId('quote_id');
        });
        Schema::dropIfExists('quotes');
    }
};

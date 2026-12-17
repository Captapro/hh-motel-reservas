<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_note_staff_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_note_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->unique(['shift_note_id', 'staff_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_note_staff_reads');
    }
};

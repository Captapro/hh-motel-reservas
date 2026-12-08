<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_close_times', function (Blueprint $table) {
            $table->id();
            // 1 = lunes ... 7 = domingo: el día en que ocurre el cierre (una hora de madrugada va en su propio día).
            $table->unsignedTinyInteger('weekday');
            $table->string('close_time', 5); // "H:i"
            $table->timestamps();

            $table->unique(['weekday', 'close_time']);
        });

        Schema::table('operational_settings', function (Blueprint $table) {
            $table->boolean('shifts_auto_close')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('operational_settings', function (Blueprint $table) {
            $table->dropColumn('shifts_auto_close');
        });
        Schema::dropIfExists('shift_close_times');
    }
};

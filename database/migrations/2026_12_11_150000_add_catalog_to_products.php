<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catálogo de productos (en línea e impreso): cada producto dice en qué
     * tríptico va (sex shop, bebidas, para picar), si además se ve en la
     * página pública, y puede tener descripción y una foto. La foto vive en
     * su propia tabla (base64) para no cargarla en cada lectura de productos.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('catalog_section', 20)->nullable();
            $table->boolean('catalog_online')->default(false);
            $table->string('description', 200)->nullable();
        });

        Schema::create('product_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mime', 40);
            $table->longText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_photos');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['catalog_section', 'catalog_online', 'description']);
        });
    }
};

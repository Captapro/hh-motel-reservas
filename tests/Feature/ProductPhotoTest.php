<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductPhotoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $files = ['0001_01_01_000000_create_users_table.php', '2026_08_18_120001_add_role_to_users_table.php', '2026_10_23_210000_allow_soporte_role_on_users.php', '2026_08_18_120018_create_audit_logs_table.php'];
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (preg_match('/_(create_products_table|add_category_to_products|add_low_stock_threshold_to_products|add_catalog_to_products|add_inventory_to_products_table)/', $path)) {
                $files[] = basename($path);
            }
        }
        sort($files);
        foreach ($files as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    public function test_a_photo_is_uploaded_and_shown_only_to_the_team(): void
    {
        $product = Product::create(['name' => 'Cerveza', 'price' => 3000, 'track_inventory' => true, 'stock' => 5, 'low_stock_threshold' => 2, 'display_order' => 0, 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'administrador']))->put(route('admin.products.update', $product), [
            'name' => 'Cerveza', 'price' => 3000, 'track_inventory' => 1, 'stock' => 5, 'low_stock_threshold' => 2, 'display_order' => 0, 'is_active' => 1,
            'photo' => UploadedFile::fake()->image('lata.jpg', 300, 600),
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($product->thumbUrl());
        $this->get(route('products.photo', $product))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('admin.products.index'))->assertOk()->assertSee('productos-foto/'.$product->id);

        auth()->logout();
        $this->get(route('products.photo', $product))->assertRedirect();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductBarcodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_list_links_to_each_products_thermal_barcode_label(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Thermal Label Product', 'THERMAL-01');
        $secondProduct = $this->createProduct('Second Thermal Label Product', 'THERMAL-02');

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee(route('products.barcode', $product), false)
            ->assertSee(route('products.barcode', $secondProduct), false)
            ->assertSee('d-flex flex-nowrap align-items-center gap-1', false)
            ->assertSee('Barcode / print');
    }

    public function test_admin_can_view_and_print_a_product_as_a_50_by_30_mm_thermal_label(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct(
            'Thermal Label Product',
            'THERMAL-01',
            ['https://example.com/thermal-product.jpg']
        );

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('products.barcode', $product))
            ->assertOk()
            ->assertViewIs('products.barcode')
            ->assertSee('size: 50mm 30mm', false)
            ->assertSee('50 x 30 mm thermal sticker')
            ->assertSee('Product images')
            ->assertSee('https://example.com/thermal-product.jpg', false)
            ->assertSee('Thermal Label Product')
            ->assertSee('THERMAL-01')
            ->assertSee('Code 128 barcode for THERMAL-01', false)
            ->assertSee('window.print()', false);
    }

    public function test_product_barcode_requires_an_admin_session(): void
    {
        $product = $this->createProduct('Thermal Label Product', 'THERMAL-01');

        $this->get(route('products.barcode', $product))
            ->assertRedirect(route('login'));
    }

    public function test_unsupported_sku_returns_to_the_product_list_with_an_error(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Unsupported SKU Product', '商品-01');

        $this->withSession(['admin_user_id' => $admin->id])
            ->from(route('products.index'))
            ->get(route('products.barcode', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas(
                'error',
                'This SKU contains characters unsupported by a Code 128 barcode. Edit it to use printable ASCII characters.'
            );
    }

    private function createProduct(string $name, string $sku, array $imageUrls = []): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'sku' => $sku,
            'price' => 1000,
            'currency' => 'PKR',
            'stock_quantity' => 2,
            'image_urls' => $imageUrls,
            'media_paths' => [],
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\CatalogImport;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileAdminApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_requires_mobile_authentication(): void
    {
        $this->getJson(route('mobile-scanner.dashboard'))
            ->assertUnauthorized();
    }

    public function test_dashboard_returns_store_metrics_and_recent_orders(): void
    {
        $this->createToken();
        $this->createProduct('Dashboard Suit', 'DASH-SUIT-1', 4);
        $this->createOrder('GCH-DASH-001', 'pending', 1800);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson(route('mobile-scanner.dashboard'))
            ->assertOk()
            ->assertJsonPath('stats.products', 1)
            ->assertJsonPath('stats.orders', 1)
            ->assertJsonPath('stats.pending_orders', 1)
            ->assertJsonPath('recent_orders.0.order_number', 'GCH-DASH-001');
    }

    public function test_mobile_order_cancellation_returns_stock_and_json_order(): void
    {
        $this->createToken();
        $product = $this->createProduct('Returned Order Suit', 'RETURN-SUIT-1', 0);
        $order = $this->createOrder('GCH-RETURN-001', 'delivered', 1800);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'returned_quantity' => 0,
            'unit_price' => 1800,
            'line_total' => 1800,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->patchJson(route('mobile-scanner.orders.update', $order), [
                'status' => 'cancelled',
                'admin_note' => 'Cancelled from the mobile app.',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled');

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'admin_note' => 'Cancelled from the mobile app.',
        ]);
    }

    public function test_mobile_bulk_sale_updates_stock_and_returns_created_order(): void
    {
        $this->createToken();
        $product = $this->createProduct('Bulk Sale Suit', 'BULK-SUIT-1', 3);

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('mobile-scanner.products.bulk-sale'), [
                'product_ids' => [$product->id],
                'quantities' => [$product->id => 2],
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Bulk in-store sale recorded and stock updated.');

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('order_items', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
    }

    public function test_mobile_catalog_finalization_creates_draft_products_and_images(): void
    {
        Storage::fake('public');
        $this->createToken();
        $catalog = CatalogImport::create([
            'name' => 'Mobile Spring Collection',
            'pdf_path' => 'catalog-imports/spring.pdf',
            'status' => 'uploaded',
        ]);
        Storage::disk('public')->put($catalog->pdf_path, '%PDF test catalog');

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('mobile-scanner.catalog-imports.finalize', $catalog), [
                'products' => [[
                    'name' => 'Mobile Catalog Suit',
                    'sku' => 'MOBILE-CATALOG-01',
                    'retail_price' => 2400,
                    'discount_percent' => 0,
                    'stock_quantity' => 2,
                    'gender' => 'women',
                    'images' => [
                        'data:image/png;base64,'.base64_encode(str_repeat('x', 128)),
                    ],
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('message', '1 draft products created. Review the catalog before publishing.');

        $product = Product::query()
            ->where('catalog_import_id', $catalog->id)
            ->firstOrFail();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Mobile Catalog Suit',
            'sku' => 'MOBILE-CATALOG-01',
            'stock_quantity' => 2,
            'active' => false,
        ]);
        $this->assertSame('completed', $catalog->fresh()->status);
        $this->assertCount(1, $product->media_paths);
    }

    private string $token;

    private function createToken(): void
    {
        $user = User::factory()->create();
        $this->token = Str::random(80);
        $user->scannerApiTokens()->create([
            'token_hash' => hash('sha256', $this->token),
            'expires_at' => now()->addDay(),
        ]);
    }

    private function createProduct(string $name, string $sku, int $stock): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => $sku,
            'price' => 1800,
            'currency' => 'PKR',
            'stock_quantity' => $stock,
            'active' => true,
            'image_urls' => [],
            'media_paths' => [],
        ]);
    }

    private function createOrder(string $orderNumber, string $status, float $total): Order
    {
        return Order::create([
            'order_number' => $orderNumber,
            'status' => $status,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'currency' => 'PKR',
            'subtotal' => $total,
            'shipping_amount' => 0,
            'discount_amount' => 0,
            'total' => $total,
            'customer_name' => 'Mobile Customer',
            'customer_phone' => '+9200000000',
            'shipping_address' => 'Main Road',
            'shipping_city' => 'Lahore',
        ]);
    }
}

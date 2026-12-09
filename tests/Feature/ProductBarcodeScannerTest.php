<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductBarcodeScannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_the_mobile_barcode_scanner(): void
    {
        $admin = User::factory()->create();

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('barcode-scanner.index'))
            ->assertOk()
            ->assertViewIs('products.scanner')
            ->assertSee('Start camera')
            ->assertSee('locally bundled Code 128 decoder')
            ->assertSee('Scan with a scanner or enter SKU')
            ->assertSee('Each label identifies a product SKU');
    }

    public function test_mobile_barcode_scanner_requires_an_admin_session(): void
    {
        $this->get(route('barcode-scanner.index'))
            ->assertRedirect(route('login'));
    }

    public function test_scan_lookup_shows_product_image_stock_and_returnable_sales(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Scan-ready Suit', 'SCAN-SUIT-01', 0, [
            'https://example.com/scan-suit.jpg',
        ]);
        $orderItem = $this->createDeliveredSale($product, 2);

        $this->withSession(['admin_user_id' => $admin->id])
            ->getJson(route('barcode-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonPath('product.name', 'Scan-ready Suit')
            ->assertJsonPath('product.sku', 'SCAN-SUIT-01')
            ->assertJsonPath('product.stock_quantity', 0)
            ->assertJsonPath('product.image_url', 'https://example.com/scan-suit.jpg')
            ->assertJsonPath('returnable_sales.0.order_item_id', $orderItem->id)
            ->assertJsonPath('returnable_sales.0.remaining_quantity', 2);
    }

    public function test_scan_lookup_includes_older_returnable_sales_in_history(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Long-history Suit', 'LONG-HISTORY-01', 0);
        $returnableSale = $this->createDeliveredSale($product, 1);

        for ($sale = 0; $sale < 20; $sale++) {
            $this->createDeliveredSale($product, 1, 1);
        }

        $this->withSession(['admin_user_id' => $admin->id])
            ->getJson(route('barcode-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonCount(21, 'sales_history')
            ->assertJsonPath('sales_history.20.order_item_id', $returnableSale->id)
            ->assertJsonPath('sales_history.20.returned_quantity', 0)
            ->assertJsonPath('sales_history.20.remaining_quantity', 1)
            ->assertJsonPath('returnable_sales.0.order_item_id', $returnableSale->id);
    }

    public function test_scan_lookup_returns_not_found_for_an_unknown_sku(): void
    {
        $admin = User::factory()->create();

        $this->withSession(['admin_user_id' => $admin->id])
            ->getJson(route('barcode-scanner.lookup', ['sku' => 'UNKNOWN-SKU']))
            ->assertNotFound();
    }

    public function test_scanning_a_product_can_record_one_sale_and_decrease_stock(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Saleable Suit', 'SALE-SUIT-01', 1);

        $this->withSession(['admin_user_id' => $admin->id])
            ->postJson(route('products.sales.store', $product), ['quantity' => 1])
            ->assertCreated()
            ->assertJsonPath('message', 'Sale recorded and stock updated.')
            ->assertJsonPath('stock_quantity', 0);

        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('order_items', [
            'product_id' => $product->id,
            'sku' => $product->sku,
            'quantity' => 1,
            'returned_quantity' => 0,
        ]);
    }

    public function test_scanning_again_after_a_sale_shows_the_return_option_and_both_dates(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Returned Suit', 'RETURN-SUIT-02', 1);

        $this->withSession(['admin_user_id' => $admin->id])
            ->postJson(route('products.sales.store', $product), ['quantity' => 1])
            ->assertCreated();

        $sale = OrderItem::query()->where('product_id', $product->id)->firstOrFail();
        $this->getJson(route('barcode-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonPath('returnable_sales.0.order_item_id', $sale->id)
            ->assertJsonPath('returnable_sales.0.sold_at', $sale->created_at->format('d M Y'))
            ->assertJsonPath('returnable_sales.0.remaining_quantity', 1)
            ->assertJsonPath('product.created_at', $product->created_at->format('d M Y'))
            ->assertJsonPath('sales_history.0.order_item_id', $sale->id)
            ->assertJsonPath('sales_history.0.quantity', 1);

        $this->postJson(route('order-items.return', $sale), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('remaining_quantity', 0);

        $this->assertSame(1, $product->fresh()->stock_quantity);

        $this->getJson(route('barcode-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonCount(0, 'returnable_sales')
            ->assertJsonPath('sales_history.0.returned_quantity', 1);
    }

    public function test_admin_can_return_a_sold_item_once_and_restore_stock(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Returnable Suit', 'RETURN-SUIT-01', 0);
        $orderItem = $this->createDeliveredSale($product, 1);

        $this->withSession(['admin_user_id' => $admin->id])
            ->postJson(route('order-items.return', $orderItem), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('message', 'Return recorded and stock updated.')
            ->assertJsonPath('remaining_quantity', 0)
            ->assertJsonPath('stock_quantity', 1);

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('order_items', [
            'id' => $orderItem->id,
            'returned_quantity' => 1,
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->getJson(route('barcode-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonCount(0, 'returnable_sales');
    }

    public function test_admin_cannot_return_more_than_the_unreturned_sale_quantity(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Already Returned Suit', 'RETURNED-SUIT-01', 0);
        $orderItem = $this->createDeliveredSale($product, 1, 1);

        $this->withSession(['admin_user_id' => $admin->id])
            ->postJson(route('order-items.return', $orderItem), ['quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity']);

        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertSame(1, $orderItem->fresh()->returned_quantity);
    }

    public function test_cancelling_a_partially_returned_order_restores_only_the_remaining_stock(): void
    {
        $admin = User::factory()->create();
        $product = $this->createProduct('Partially Returned Suit', 'PARTIAL-RETURN-01', 1);
        $orderItem = $this->createDeliveredSale($product, 2, 1);

        $this->withSession(['admin_user_id' => $admin->id])
            ->patch(route('orders.update', $orderItem->order), [
                'status' => 'cancelled',
                'admin_note' => 'Cancel remaining unit.',
            ])
            ->assertRedirect();

        $this->assertSame(2, $product->fresh()->stock_quantity);
        $this->assertSame('cancelled', $orderItem->order->fresh()->status);
    }

    private function createProduct(string $name, string $sku, int $stock, array $imageUrls = []): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => Str::slug($name),
            'sku' => $sku,
            'price' => 1800,
            'currency' => 'PKR',
            'stock_quantity' => $stock,
            'image_urls' => $imageUrls,
            'media_paths' => [],
        ]);
    }

    private function createDeliveredSale(Product $product, int $quantity, int $returnedQuantity = 0): OrderItem
    {
        $total = $quantity * (float) $product->price;
        $order = Order::create([
            'order_number' => 'TEST-'.Str::upper(Str::random(8)),
            'status' => 'delivered',
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'currency' => $product->currency,
            'subtotal' => $total,
            'total' => $total,
            'delivered_at' => now(),
        ]);

        return $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => $quantity,
            'returned_quantity' => $returnedQuantity,
            'unit_price' => $product->price,
            'line_total' => $total,
        ]);
    }
}

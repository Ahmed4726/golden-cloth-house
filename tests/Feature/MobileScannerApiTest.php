<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileScannerApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_scanner_api_requires_a_valid_bearer_token(): void
    {
        $this->getJson(route('mobile-scanner.lookup', ['sku' => 'UNKNOWN-SKU']))
            ->assertUnauthorized();

        $this->postJson(route('mobile-scanner.login'), [
            'email' => 'admin@example.com',
            'password' => 'incorrect-password',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'The provided credentials are incorrect.');
    }

    public function test_admin_can_scan_sell_rescan_return_and_sign_out_from_mobile_api(): void
    {
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $product = $this->createProduct('Mobile Scanner Suit', 'MOBILE-SCAN-01', 1);

        $login = $this->postJson(route('mobile-scanner.login'), [
            'email' => 'admin@example.com',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $admin->id);
        $token = $login->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('mobile-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonPath('product.sku', $product->sku)
            ->assertJsonPath('product.stock_quantity', 1);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('mobile-scanner.sale', $product), ['quantity' => 1])
            ->assertCreated()
            ->assertJsonPath('stock_quantity', 0);

        $sale = OrderItem::query()->where('product_id', $product->id)->firstOrFail();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('mobile-scanner.lookup', ['sku' => $product->sku]))
            ->assertOk()
            ->assertJsonPath('returnable_sales.0.order_item_id', $sale->id)
            ->assertJsonPath('sales_history.0.returned_quantity', 0);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('mobile-scanner.return', $sale), ['quantity' => 1])
            ->assertOk()
            ->assertJsonPath('stock_quantity', 1)
            ->assertJsonPath('remaining_quantity', 0);

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('order_items', [
            'id' => $sale->id,
            'returned_quantity' => 1,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('mobile-scanner.logout'))
            ->assertOk();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('mobile-scanner.lookup', ['sku' => $product->sku]))
            ->assertUnauthorized();
        $this->assertDatabaseMissing('scanner_api_tokens', [
            'token_hash' => hash('sha256', $token),
        ]);
    }

    public function test_expired_mobile_scanner_tokens_are_rejected_and_deleted(): void
    {
        $admin = User::factory()->create();
        $token = 'expired-scanner-token';
        $storedToken = $admin->scannerApiTokens()->create([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->subMinute(),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('mobile-scanner.lookup', ['sku' => 'UNKNOWN-SKU']))
            ->assertUnauthorized();

        $this->assertDatabaseMissing('scanner_api_tokens', ['id' => $storedToken->id]);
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
}

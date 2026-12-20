<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileStorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_home_returns_active_slides_and_available_products_for_guests(): void
    {
        $category = Category::create([
            'name' => 'New Arrivals',
            'slug' => 'new-arrivals',
            'active' => true,
        ]);
        HomepageSlide::create([
            'title' => 'Summer edit',
            'image_path' => null,
            'active' => true,
        ]);
        HomepageSlide::create([
            'title' => 'Hidden promotion',
            'active' => false,
        ]);
        $featuredProduct = $this->createProduct('Linen Set', 2, [
            'category_id' => $category->id,
            'featured' => true,
        ]);
        $this->createProduct('Sold Out Linen', 0);
        $this->createProduct('Hidden Linen', 4, ['active' => false]);

        $this->getJson(route('mobile-storefront.home'))
            ->assertOk()
            ->assertJsonPath('slides.0.title', 'Summer edit')
            ->assertJsonMissing(['title' => 'Hidden promotion'])
            ->assertJsonPath('categories.0.slug', 'new-arrivals')
            ->assertJsonPath('featured_products.0.id', $featuredProduct->id)
            ->assertJsonMissing(['name' => 'Sold Out Linen'])
            ->assertJsonMissing(['name' => 'Hidden Linen']);
    }

    public function test_guest_can_search_filter_paginate_and_view_active_products(): void
    {
        $category = Category::create([
            'name' => 'Summer',
            'slug' => 'summer',
            'active' => true,
        ]);
        $product = $this->createProduct('Summer Cotton Set', 3, ['category_id' => $category->id]);
        $this->createProduct('Winter Wool Set', 2);
        $inactive = $this->createProduct('Private Summer Design', 1, ['active' => false]);

        $this->getJson(route('mobile-storefront.products', [
            'q' => 'Summer',
            'category' => 'summer',
            'page' => 1,
        ]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonMissing(['id' => $inactive->id]);

        $this->getJson(route('mobile-storefront.product', $product))
            ->assertOk()
            ->assertJsonPath('product.id', $product->id)
            ->assertJsonPath('product.name', 'Summer Cotton Set');

        $this->getJson(route('mobile-storefront.product', $inactive))
            ->assertNotFound();
    }

    public function test_guest_checkout_creates_cod_order_and_decrements_each_product_stock(): void
    {
        Mail::fake();
        $first = $this->createProduct('Checkout Linen', 3, ['price' => 2000]);
        $second = $this->createProduct('Checkout Cotton', 2, ['price' => 1500]);

        $response = $this->postJson(route('mobile-storefront.checkout'), [
            'items' => [
                ['product_id' => $first->id, 'quantity' => 2],
                ['product_id' => $second->id, 'quantity' => 1],
            ],
            'customer_name' => 'Mobile Customer',
            'customer_phone' => '+92 300 1234567',
            'customer_email' => 'mobile@example.test',
            'shipping_address' => '12 Main Road',
            'shipping_city' => 'Lahore',
            'shipping_area' => 'Gulberg',
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('currency', 'PKR');

        $order = Order::query()->where('order_number', $response->json('order_number'))->firstOrFail();
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame('unpaid', $order->payment_status);
        $this->assertSame(2, $order->items()->count());
        $this->assertSame(1, $first->fresh()->stock_quantity);
        $this->assertSame(1, $second->fresh()->stock_quantity);
    }

    public function test_guest_checkout_rejects_insufficient_stock_without_creating_an_order(): void
    {
        $product = $this->createProduct('Limited Stock Set', 1);

        $this->postJson(route('mobile-storefront.checkout'), [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'customer_name' => 'Mobile Customer',
            'customer_phone' => '03001234567',
            'shipping_address' => '12 Main Road',
            'shipping_city' => 'Lahore',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_admin_product_edit_requires_authentication_and_updates_editable_fields(): void
    {
        $product = $this->createProduct('Original Linen', 3);

        $this->patchJson(route('mobile-scanner.products.update', $product), [
            'name' => 'Updated Linen Set',
            'sku' => 'UPDATED-LINEN',
            'price' => 2500,
            'stock_quantity' => 0,
            'category' => 'Summer',
            'description' => 'Lightweight summer linen.',
            'active' => true,
            'featured' => true,
        ])->assertUnauthorized();

        $token = $this->createAdminToken();
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson(route('mobile-scanner.products.update', $product), [
                'name' => 'Updated Linen Set',
                'sku' => 'UPDATED-LINEN',
                'price' => 2500,
                'stock_quantity' => 0,
                'category' => 'Summer',
                'description' => 'Lightweight summer linen.',
                'active' => true,
                'featured' => true,
            ])
            ->assertOk()
            ->assertJsonPath('product.name', 'Updated Linen Set')
            ->assertJsonPath('product.stock_quantity', 0)
            ->assertJsonPath('product.featured', true);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'sku' => 'UPDATED-LINEN',
            'stock_quantity' => 0,
            'description' => 'Lightweight summer linen.',
        ]);
    }

    public function test_admin_product_edit_rejects_duplicate_skus(): void
    {
        $product = $this->createProduct('Existing Product', 3, ['sku' => 'EXISTING-SKU']);
        $otherProduct = $this->createProduct('Other Product', 3, ['sku' => 'OTHER-SKU']);
        $token = $this->createAdminToken();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson(route('mobile-scanner.products.update', $otherProduct), [
                'sku' => $product->sku,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sku');

        $this->assertSame('OTHER-SKU', $otherProduct->fresh()->sku);
    }

    private function createProduct(string $name, int $stock, array $attributes = []): Product
    {
        $slug = Str::slug($name).'-'.Str::lower(Str::random(5));

        return Product::create([
            'name' => $name,
            'slug' => $slug,
            'sku' => strtoupper(Str::random(12)),
            'price' => 1800,
            'currency' => 'PKR',
            'stock_quantity' => $stock,
            'active' => true,
            'featured' => false,
            'image_urls' => [],
            'media_paths' => [],
            ...$attributes,
        ]);
    }

    private function createAdminToken(): string
    {
        $user = User::factory()->create();
        $token = Str::random(80);
        $user->scannerApiTokens()->create([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        return $token;
    }
}

<?php

namespace Tests\Feature;

use App\Enums\SocialProvider;
use App\Events\ProductSoldOut;
use App\Listeners\MarkProductSocialPostsSoldOut;
use App\Models\Product;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Models\User;
use App\Services\Social\SoldOutSocialPostUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductSoldOutSocialPostTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_reaching_zero_marks_only_linked_posts_once(): void
    {
        $product = $this->createProduct('Summer Set', 1);
        $unrelatedProduct = $this->createProduct('Winter Set', 2);
        $post = SocialPost::create([
            'product_id' => $product->id,
            'title' => 'Summer Set launch',
            'caption' => "Light cotton collection\n\nSOLD OUT",
            'status' => 'published',
        ]);
        $unrelatedPost = SocialPost::create([
            'product_id' => $unrelatedProduct->id,
            'title' => 'Winter Set launch',
            'caption' => 'Warm wool collection',
        ]);

        $product->decrement('stock_quantity');
        app(MarkProductSocialPostsSoldOut::class)->handle(new ProductSoldOut($product->id));

        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertSame('Summer Set launch - SOLD OUT', $post->fresh()->title);
        $this->assertSame("#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection", $post->fresh()->caption);
        $this->assertSame('Winter Set launch', $unrelatedPost->fresh()->title);
        $this->assertSame('Warm wool collection', $unrelatedPost->fresh()->caption);
        $this->assertSame(1, substr_count($post->fresh()->title, 'SOLD OUT'));
        $this->assertSame(1, substr_count($post->fresh()->caption, 'SOLD OUT'));
    }

    public function test_stock_updates_above_zero_leave_linked_posts_unchanged(): void
    {
        $product = $this->createProduct('In Stock Set', 3);
        $post = SocialPost::create([
            'product_id' => $product->id,
            'title' => 'In Stock Set launch',
            'caption' => 'Available now',
        ]);

        $product->update(['stock_quantity' => 2]);

        $this->assertSame('In Stock Set launch', $post->fresh()->title);
        $this->assertSame('Available now', $post->fresh()->caption);
    }

    public function test_sold_out_marker_fits_the_social_post_title_limit(): void
    {
        $product = $this->createProduct('Long Title Set', 1);
        $post = SocialPost::create([
            'product_id' => $product->id,
            'title' => str_repeat('A', 250),
            'caption' => 'Available now',
        ]);

        $product->decrement('stock_quantity');

        $this->assertSame(255, mb_strlen($post->fresh()->title));
        $this->assertTrue(str_ends_with($post->fresh()->title, ' - SOLD OUT'));
    }

    public function test_facebook_publication_caption_is_updated_remotely(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/facebook-post-2' => Http::response(['success' => true]),
        ]);

        $connection = $this->createConnection(SocialProvider::Facebook);
        $post = SocialPost::create([
            'title' => 'Summer Set - SOLD OUT',
            'caption' => "#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection",
        ]);
        $publication = $this->createPublication($post, $connection, SocialProvider::Facebook, 'facebook-post-2');

        app(SoldOutSocialPostUpdater::class)->updateForSoldOut($publication->id);

        $this->assertNull($publication->fresh()->error);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://graph.facebook.com/facebook-post-2'
            && $request['message'] === "#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection"
            && $request['access_token'] === 'test-token');
    }

    public function test_youtube_publication_updates_title_and_description_without_losing_category(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/youtube/v3/videos*' => Http::response([
                'items' => [
                    ['snippet' => ['title' => 'Summer Set', 'description' => 'Available now', 'categoryId' => '22']],
                ],
            ]),
        ]);

        $connection = $this->createConnection(SocialProvider::YouTube, [
            'token_expires_at' => now()->addHour(),
        ]);
        $longTitle = str_repeat('Summer collection ', 8);
        $post = SocialPost::create([
            'title' => $longTitle,
            'caption' => "#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection",
        ]);
        $publication = $this->createPublication($post, $connection, SocialProvider::YouTube, 'youtube-video-1');

        app(SoldOutSocialPostUpdater::class)->updateForSoldOut($publication->id);

        $this->assertNull($publication->fresh()->error);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
            && $request->url() === 'https://www.googleapis.com/youtube/v3/videos?part=snippet'
            && mb_strlen($request['snippet']['title']) === 100
            && str_ends_with($request['snippet']['title'], 'SOLD OUT')
            && $request['snippet']['description'] === "#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection"
            && $request['snippet']['categoryId'] === '22');
    }

    public function test_instagram_adds_a_sold_out_comment_to_the_published_media(): void
    {
        Http::preventStrayRequests();
        $message = "🚨 SOLD OUT!\n\nThis product is currently out of stock.\nThank you for your amazing response! ❤️\n\nStay tuned for upcoming collections.";
        Http::fake([
            'https://graph.facebook.com/instagram-media-1/comments' => Http::response(['id' => 'instagram-comment-1']),
        ]);

        $connection = $this->createConnection(SocialProvider::Instagram);
        $post = SocialPost::create([
            'title' => 'Summer Set - SOLD OUT',
            'caption' => "$message\n\nLight cotton collection",
        ]);
        $publication = $this->createPublication($post, $connection, SocialProvider::Instagram, 'instagram-media-1');

        app(SoldOutSocialPostUpdater::class)->updateForSoldOut($publication->id);
        app(SoldOutSocialPostUpdater::class)->updateForSoldOut($publication->id);

        $this->assertNull($publication->fresh()->error);
        $this->assertSame('instagram-comment-1', $publication->fresh()->response['sold_out_comment_id']);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://graph.facebook.com/instagram-media-1/comments'
            && $request['message'] === $message
            && $request['access_token'] === 'test-user-token');
    }

    public function test_instagram_comment_permission_failure_is_recorded(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://graph.facebook.com/instagram-media-1/comments' => Http::response([
                'error' => ['message' => 'Missing instagram_manage_comments permission.'],
            ], 400),
        ]);
        $message = "🚨 SOLD OUT!\n\nThis product is currently out of stock.\nThank you for your amazing response! ❤️\n\nStay tuned for upcoming collections.";

        $connection = $this->createConnection(SocialProvider::Instagram);
        $post = SocialPost::create([
            'title' => 'Summer Set - SOLD OUT',
            'caption' => "#sold 🧾🏷️SOLD OUT🏷️🧾\n\nLight cotton collection",
        ]);
        $publication = $this->createPublication($post, $connection, SocialProvider::Instagram, 'instagram-media-1');

        app(SoldOutSocialPostUpdater::class)->updateForSoldOut($publication->id);

        $this->assertStringContainsString('Instagram SOLD OUT comment failed', $publication->fresh()->error);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://graph.facebook.com/instagram-media-1/comments'
            && $request['message'] === $message);
    }

    public function test_reconnecting_instagram_retries_comments_for_linked_sold_out_products(): void
    {
        Http::preventStrayRequests();
        $message = "🚨 SOLD OUT!\n\nThis product is currently out of stock.\nThank you for your amazing response! ❤️\n\nStay tuned for upcoming collections.";
        Http::fake([
            'https://graph.facebook.com/instagram-media-1/comments' => Http::response(['id' => 'instagram-comment-1']),
        ]);

        $connection = $this->createConnection(SocialProvider::Instagram);
        $soldOutProduct = $this->createProduct('Sold Out Set', 0);
        $inStockProduct = $this->createProduct('In Stock Set', 2);
        $soldOutPost = SocialPost::create([
            'product_id' => $soldOutProduct->id,
            'title' => 'Sold Out Set - SOLD OUT',
            'caption' => 'Available now',
        ]);
        $inStockPost = SocialPost::create([
            'product_id' => $inStockProduct->id,
            'title' => 'In Stock Set',
            'caption' => 'Available now',
        ]);
        $soldOutPublication = $this->createPublication($soldOutPost, $connection, SocialProvider::Instagram, 'instagram-media-1');
        $inStockPublication = $this->createPublication($inStockPost, $connection, SocialProvider::Instagram, 'instagram-media-2');

        app(SoldOutSocialPostUpdater::class)->retrySoldOutInstagramPublicationsFor($connection);

        $this->assertSame('instagram-comment-1', $soldOutPublication->fresh()->response['sold_out_comment_id']);
        $this->assertArrayNotHasKey('sold_out_comment_id', $inStockPublication->fresh()->response ?? []);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['message'] === $message);
    }

    public function test_instagram_oauth_callback_retries_a_failed_sold_out_comment(): void
    {
        Http::preventStrayRequests();
        $graphUrl = rtrim(config('social.meta.graph_url'), '/');
        Http::fake([
            config('social.oauth.instagram.token_url').'*' => Http::sequence()
                ->push(['access_token' => 'short-lived-user-token'])
                ->push(['access_token' => 'long-lived-user-token', 'expires_in' => 5184000]),
            "$graphUrl/me/accounts*" => Http::response([
                'data' => [[
                    'id' => 'facebook-page-1',
                    'name' => 'Golden Cloth House',
                    'access_token' => 'new-page-token',
                    'instagram_business_account' => ['id' => 'instagram-account-1'],
                ]],
            ]),
            "$graphUrl/instagram-media-1/comments" => Http::response(['id' => 'instagram-comment-1']),
        ]);

        $admin = User::factory()->create();
        $connection = $this->createConnection(SocialProvider::Instagram, [
            'external_id' => 'instagram-account-1',
        ]);
        $product = $this->createProduct('Sold Out Set', 0);
        $post = SocialPost::create([
            'product_id' => $product->id,
            'title' => 'Sold Out Set - SOLD OUT',
            'caption' => 'Available now',
        ]);
        $publication = $this->createPublication($post, $connection, SocialProvider::Instagram, 'instagram-media-1');
        $state = str_repeat('a', 48);

        $this->withSession([
            'admin_user_id' => $admin->id,
            'social_oauth_state' => $state,
            'social_oauth_provider' => 'instagram',
        ])->get(route('social.oauth.callback', [
            'provider' => 'instagram',
            'state' => $state,
            'code' => 'oauth-code',
        ]))
            ->assertRedirect(route('connections.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('new-page-token', $connection->fresh()->access_token);
        $this->assertSame('long-lived-user-token', $connection->fresh()->instagram_user_access_token);
        $this->assertSame('instagram-comment-1', $publication->fresh()->response['sold_out_comment_id']);
        Http::assertSent(fn (Request $request): bool => $request->url() === "$graphUrl/instagram-media-1/comments"
            && $request['access_token'] === 'long-lived-user-token');
    }

    private function createProduct(string $name, int $stock): Product
    {
        $slug = strtolower(str_replace(' ', '-', $name));

        return Product::create([
            'name' => $name,
            'slug' => $slug,
            'sku' => strtoupper($slug),
            'price' => 3500,
            'currency' => 'PKR',
            'stock_quantity' => $stock,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createConnection(SocialProvider $provider, array $attributes = []): SocialConnection
    {
        return SocialConnection::create([
            'provider' => $provider,
            'name' => 'Test account',
            'external_id' => 'account-1',
            'access_token' => 'test-token',
            'instagram_user_access_token' => $provider === SocialProvider::Instagram ? 'test-user-token' : null,
            'active' => true,
            'status' => 'connected',
            ...$attributes,
        ]);
    }

    private function createPublication(
        SocialPost $post,
        SocialConnection $connection,
        SocialProvider $provider,
        string $externalId
    ): SocialPostPublication {
        return SocialPostPublication::create([
            'social_post_id' => $post->id,
            'social_connection_id' => $connection->id,
            'provider' => $provider,
            'status' => 'published',
            'external_id' => $externalId,
        ]);
    }
}

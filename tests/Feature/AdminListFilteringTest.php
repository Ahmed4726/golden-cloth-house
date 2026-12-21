<?php

namespace Tests\Feature;

use App\Enums\SocialProvider;
use App\Models\Brand;
use App\Models\CatalogImport;
use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminListFilteringTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_search_and_filter_products(): void
    {
        $admin = User::factory()->create();
        $category = Category::create(['name' => 'Women Unstitched', 'slug' => 'women-unstitched']);
        $brand = Brand::create(['name' => 'Zeest', 'slug' => 'zeest']);

        Product::create([
            'name' => 'Zeest Vol-259 Design 01',
            'slug' => 'zeest-vol-259-design-01',
            'sku' => 'ZEEST-259-01',
            'price' => 4999,
            'currency' => 'PKR',
            'stock_quantity' => 3,
            'category' => 'Women Unstitched',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'active' => true,
            'image_urls' => [],
            'media_paths' => [],
        ]);
        Product::create([
            'name' => 'Zeest Hidden Design',
            'slug' => 'zeest-hidden-design',
            'sku' => 'ZEEST-HIDDEN',
            'price' => 4999,
            'currency' => 'PKR',
            'stock_quantity' => 3,
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'active' => false,
            'image_urls' => [],
            'media_paths' => [],
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('products.index', [
                'q' => 'ZEEST-259-01',
                'category_id' => $category->id,
                'brand_id' => $brand->id,
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertSee('Zeest Vol-259 Design 01')
            ->assertDontSee('Zeest Hidden Design')
            ->assertSee('value="ZEEST-259-01"', false);
    }

    public function test_admin_can_search_and_filter_categories_and_brands(): void
    {
        $admin = User::factory()->create();
        Category::create(['name' => 'Women Unstitched', 'slug' => 'women-unstitched', 'active' => true]);
        Category::create(['name' => 'Women Hidden', 'slug' => 'women-hidden', 'active' => false]);
        Brand::create(['name' => 'Zeest', 'slug' => 'zeest', 'active' => true]);
        Brand::create(['name' => 'Zeest Archive', 'slug' => 'zeest-archive', 'active' => false]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('categories.index', ['q' => 'Women', 'status' => 'active']))
            ->assertOk()
            ->assertSee('Women Unstitched')
            ->assertDontSee('Women Hidden');

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('brands.index', ['q' => 'Zeest', 'status' => 'active']))
            ->assertOk()
            ->assertSee('Zeest')
            ->assertDontSee('Zeest Archive');
    }

    public function test_admin_can_filter_and_paginate_slides(): void
    {
        $admin = User::factory()->create();

        foreach (range(1, 21) as $number) {
            HomepageSlide::create([
                'title' => 'Campaign '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
                'active' => true,
            ]);
        }
        HomepageSlide::create(['title' => 'Campaign Hidden', 'active' => false]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('slides.index', ['q' => 'Campaign', 'status' => 'active', 'page' => 2]))
            ->assertOk()
            ->assertSee('Campaign 21')
            ->assertDontSee('Campaign Hidden')
            ->assertSee('page=1', false);
    }

    public function test_admin_can_filter_catalogs_and_social_posts(): void
    {
        $admin = User::factory()->create();
        CatalogImport::create([
            'name' => 'Zeest Vol-259',
            'pdf_path' => 'catalog-imports/zeest.pdf',
            'status' => 'published',
        ]);
        CatalogImport::create([
            'name' => 'Zeest Draft Catalog',
            'pdf_path' => 'catalog-imports/draft.pdf',
            'status' => 'uploaded',
        ]);
        SocialPost::create(['title' => 'Zeest Launch', 'caption' => 'New collection', 'status' => 'published']);
        SocialPost::create(['title' => 'Zeest Draft', 'caption' => 'Coming soon', 'status' => 'draft']);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('catalog-imports.index', ['q' => 'Zeest', 'status' => 'published']))
            ->assertOk()
            ->assertSee('Zeest Vol-259')
            ->assertDontSee('Zeest Draft Catalog');

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('posts.index', ['q' => 'New collection', 'status' => 'published']))
            ->assertOk()
            ->assertSee('Zeest Launch')
            ->assertDontSee('Zeest Draft');
    }

    public function test_admin_can_filter_social_connections_by_provider_and_enabled_state(): void
    {
        $admin = User::factory()->create();
        SocialConnection::create([
            'provider' => SocialProvider::Facebook,
            'name' => 'Golden Facebook Page',
            'active' => true,
            'status' => 'connected',
        ]);
        SocialConnection::create([
            'provider' => SocialProvider::Instagram,
            'name' => 'Golden Instagram',
            'active' => false,
            'status' => 'pending',
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('connections.index', [
                'q' => 'Golden Facebook',
                'provider' => 'facebook',
                'active' => '1',
            ]))
            ->assertOk()
            ->assertSee('Golden Facebook Page')
            ->assertDontSee('Golden Instagram');
    }

    public function test_connected_instagram_account_can_be_reauthorized_without_removing_it(): void
    {
        $admin = User::factory()->create();
        SocialConnection::create([
            'provider' => SocialProvider::Instagram,
            'name' => 'Golden Instagram',
            'external_id' => 'instagram-account-1',
            'access_token' => 'instagram-token',
            'active' => true,
            'status' => 'connected',
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('connections.index'))
            ->assertOk()
            ->assertSee('Reconnect')
            ->assertSee(route('social.oauth', 'instagram'));
    }

    public function test_instagram_reauthorization_requests_comment_permissions(): void
    {
        $admin = User::factory()->create();
        config(['social.oauth.instagram.client_id' => 'meta-app-id']);

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('social.oauth', 'instagram'));

        $query = [];
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);
        $scopes = explode(' ', $query['scope']);

        $this->assertContains('instagram_manage_comments', $scopes);
        $this->assertContains('pages_read_engagement', $scopes);
    }

    public function test_tiktok_authorization_uses_client_key_and_comma_separated_scopes(): void
    {
        $admin = User::factory()->create();
        $redirectUri = 'https://shop.example/admin/connections/tiktok/callback';
        config([
            'social.oauth.tiktok.client_id' => 'sandbox-client-key',
            'social.oauth.tiktok.redirect_uri' => $redirectUri,
        ]);

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('social.oauth', 'tiktok'));

        $query = [];
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        $response->assertRedirect();
        $this->assertSame('sandbox-client-key', $query['client_key']);
        $this->assertArrayNotHasKey('client_id', $query);
        $this->assertSame($redirectUri, $query['redirect_uri']);
        $this->assertSame('user.info.basic,video.publish,video.upload', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);

        $verifier = session('social_oauth_code_verifier');
        $this->assertIsString($verifier);
        $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $this->assertSame($expectedChallenge, $query['code_challenge']);
    }

    public function test_tiktok_authorization_rejects_an_http_callback_route(): void
    {
        $admin = User::factory()->create();
        config([
            'social.oauth.tiktok.client_id' => 'sandbox-client-key',
            'social.oauth.tiktok.redirect_uri' => 'http://shop.example/admin/connections/tiktok/callback',
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('social.oauth', 'tiktok'))
            ->assertRedirect(route('connections.index'))
            ->assertSessionHasErrors([
                'oauth' => 'TikTok requires TIKTOK_REDIRECT_URI to be an HTTPS callback URL registered in the TikTok app. Use a public HTTPS domain or tunnel URL.',
            ]);
    }

    public function test_tiktok_token_exchange_uses_the_configured_redirect_uri(): void
    {
        Http::preventStrayRequests();

        $admin = User::factory()->create();
        $redirectUri = 'https://shop.example/admin/connections/tiktok/callback';
        config([
            'social.oauth.tiktok.client_id' => 'sandbox-client-key',
            'social.oauth.tiktok.client_secret' => 'sandbox-client-secret',
            'social.oauth.tiktok.redirect_uri' => $redirectUri,
        ]);
        Http::fake([
            config('social.oauth.tiktok.token_url') => Http::response([
                'access_token' => 'tiktok-access-token',
                'refresh_token' => 'tiktok-refresh-token',
                'open_id' => 'tiktok-user-1',
                'expires_in' => 7200,
            ]),
        ]);

        $state = str_repeat('a', 48);
        $codeVerifier = str_repeat('b', 64);
        $this->withSession([
            'admin_user_id' => $admin->id,
            'social_oauth_state' => $state,
            'social_oauth_provider' => 'tiktok',
            'social_oauth_code_verifier' => $codeVerifier,
        ])->get(route('social.oauth.callback', [
            'provider' => 'tiktok',
            'state' => $state,
            'code' => 'authorization-code',
        ]))
            ->assertRedirect(route('connections.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('social_connections', [
            'provider' => 'tiktok',
            'external_id' => 'tiktok-user-1',
        ]);
        Http::assertSent(fn (Request $request): bool => $request->url() === config('social.oauth.tiktok.token_url')
            && $request['redirect_uri'] === $redirectUri
            && $request['code_verifier'] === $codeVerifier);
    }

    public function test_tiktok_callback_rejects_missing_pkce_verifier(): void
    {
        Http::preventStrayRequests();

        $admin = User::factory()->create();
        $state = str_repeat('a', 48);
        config(['social.oauth.tiktok.redirect_uri' => 'https://shop.example/admin/connections/tiktok/callback']);

        $this->withSession([
            'admin_user_id' => $admin->id,
            'social_oauth_state' => $state,
            'social_oauth_provider' => 'tiktok',
        ])->get(route('social.oauth.callback', [
            'provider' => 'tiktok',
            'state' => $state,
            'code' => 'authorization-code',
        ]))
            ->assertStatus(419);

        Http::assertNothingSent();
    }
}

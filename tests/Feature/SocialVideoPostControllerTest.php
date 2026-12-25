<?php

namespace Tests\Feature;

use App\Enums\SocialProvider;
use App\Models\CatalogImport;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SocialVideoPostControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_the_video_composer_with_catalogs_and_video_accounts(): void
    {
        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Winter Collection',
            'pdf_path' => 'catalogs/winter.pdf',
            'product_count' => 12,
        ]);
        $tiktok = $this->createConnection(SocialProvider::TikTok, 'Winter TikTok');
        $youtube = $this->createConnection(SocialProvider::YouTube, 'Winter YouTube');
        $facebook = $this->createConnection(SocialProvider::Facebook, 'Facebook Page');

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('video-posts.create'))
            ->assertOk()
            ->assertSee($catalog->name)
            ->assertSee('Winter TikTok')
            ->assertSee('Winter YouTube')
            ->assertDontSee('Facebook Page');

        $this->assertModelExists($tiktok);
        $this->assertModelExists($youtube);
        $this->assertModelExists($facebook);
    }

    public function test_video_composer_and_post_page_escape_untrusted_catalog_and_description_text(): void
    {
        $admin = User::factory()->create();
        $unsafeText = '<script>alert(1)</script>';
        $catalog = CatalogImport::create([
            'name' => $unsafeText,
            'pdf_path' => 'catalogs/unsafe.pdf',
        ]);
        $post = SocialPost::create([
            'title' => $catalog->name,
            'caption' => $unsafeText,
            'media_type' => 'video',
            'status' => 'draft',
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('video-posts.create'))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee($unsafeText, false);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee($unsafeText, false);
    }

    public function test_video_composer_requires_admin_authentication(): void
    {
        $this->get(route('video-posts.create'))
            ->assertRedirect('/login');
    }

    public function test_admin_can_upload_a_video_url_to_the_tiktok_draft_inbox(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/' => Http::response([
                'data' => ['publish_id' => 'draft-123'],
                'error' => ['code' => 'ok'],
            ]),
        ]);

        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Winter Collection',
            'pdf_path' => 'catalogs/winter.pdf',
        ]);
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.upload'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Preview the winter range.',
                'source' => 'url',
                'video_url' => 'https://cdn.example.com/winter-video.mp4',
                'connections' => [$connection->id],
                'action' => 'draft',
            ]);

        $post = SocialPost::firstOrFail();
        $response->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('success', 'The video was sent to your TikTok inbox. Add or edit its description in TikTok before publishing.');

        $this->assertDatabaseHas('social_posts', [
            'id' => $post->id,
            'title' => 'Winter Collection',
            'caption' => 'Preview the winter range.',
            'video_url' => 'https://cdn.example.com/winter-video.mp4',
            'status' => 'processing',
        ]);
        $this->assertDatabaseHas('social_post_publications', [
            'social_post_id' => $post->id,
            'social_connection_id' => $connection->id,
            'status' => 'processing',
            'external_id' => 'draft-123',
        ]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/'
            && $request->method() === 'POST'
            && $request['source_info']['source'] === 'PULL_FROM_URL'
            && $request['source_info']['video_url'] === 'https://cdn.example.com/winter-video.mp4'
            && ! isset($request['post_info']));
    }

    public function test_standard_tiktok_video_publishing_sends_an_empty_json_object_for_creator_info(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response([
                'data' => ['privacy_level_options' => ['PUBLIC_TO_EVERYONE']],
                'error' => ['code' => 'ok'],
            ]),
            'https://open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
                'data' => ['publish_id' => 'publish-url-123'],
                'error' => ['code' => 'ok'],
            ]),
        ]);

        $admin = User::factory()->create();
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.publish'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('posts.store'), [
                'title' => 'Summer collection',
                'caption' => 'See the summer collection.',
                'media_type' => 'video',
                'video_url' => 'https://cdn.example.com/summer.mp4',
                'connections' => [$connection->id],
                'action' => 'publish',
            ]);

        $post = SocialPost::firstOrFail();
        $response->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('success', 'Publishing was accepted and is still processing on one or more platforms.');

        $this->assertDatabaseHas('social_post_publications', [
            'social_post_id' => $post->id,
            'status' => 'processing',
            'external_id' => 'publish-url-123',
        ]);
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/creator_info/query/'
            && $request->body() === '');
    }

    public function test_admin_can_upload_a_local_video_file_for_tiktok_direct_publishing(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response([
                'data' => ['privacy_level_options' => ['PUBLIC_TO_EVERYONE']],
                'error' => ['code' => 'ok'],
            ]),
            'https://open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
                'data' => [
                    'publish_id' => 'publish-123',
                    'upload_url' => 'https://upload.example.com/video',
                ],
                'error' => ['code' => 'ok'],
            ]),
            'https://upload.example.com/video' => Http::response([], 201),
        ]);
        Storage::fake('public');

        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Summer Collection',
            'pdf_path' => 'catalogs/summer.pdf',
        ]);
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.publish,video.upload'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'New summer arrivals.',
                'source' => 'upload',
                'video_file' => UploadedFile::fake()
                    ->createWithContent('summer.mp4', str_repeat('a', 10240))
                    ->mimeType('video/mp4'),
                'connections' => [$connection->id],
                'action' => 'publish',
            ]);

        $post = SocialPost::firstOrFail();
        $storedVideoFiles = Storage::disk('public')->allFiles('social-videos');
        $this->assertCount(1, $storedVideoFiles);
        $localVideoPath = Storage::disk('public')->path($storedVideoFiles[0]);
        $this->assertFileExists($localVideoPath);
        $this->assertGreaterThan(0, filesize($localVideoPath), $localVideoPath);
        $this->assertSame('processing', $post->status, (string) $post->publications()->value('error'));
        $response->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('success', 'Video upload accepted and is processing on the selected platforms.');

        $this->assertDatabaseHas('social_posts', [
            'id' => $post->id,
            'media_type' => 'video',
            'caption' => 'New summer arrivals.',
            'status' => 'processing',
        ]);
        $this->assertDatabaseHas('social_post_publications', [
            'social_post_id' => $post->id,
            'external_id' => 'publish-123',
            'status' => 'processing',
        ]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/video/init/'
            && $request['source_info']['source'] === 'FILE_UPLOAD'
            && $request['post_info']['title'] === 'New summer arrivals.'
            && $request['post_info']['privacy_level'] === 'PUBLIC_TO_EVERYONE');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/creator_info/query/'
            && $request->method() === 'POST'
            && $request->body() === '');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://upload.example.com/video'
            && $request->method() === 'PUT'
            && $request->header('Content-Range') === ['bytes 0-10239/10240']);
    }

    public function test_admin_can_upload_a_local_video_file_to_the_tiktok_draft_inbox(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/' => Http::response([
                'data' => [
                    'publish_id' => 'draft-file-123',
                    'upload_url' => 'https://upload.example.com/draft-video',
                ],
                'error' => ['code' => 'ok'],
            ]),
            'https://upload.example.com/draft-video' => Http::response([], 201),
        ]);
        Storage::fake('public');

        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Holiday Collection',
            'pdf_path' => 'catalogs/holiday.pdf',
        ]);
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.upload'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Holiday collection preview.',
                'source' => 'upload',
                'video_file' => UploadedFile::fake()
                    ->createWithContent('holiday.mp4', str_repeat('a', 10240))
                    ->mimeType('video/mp4'),
                'connections' => [$connection->id],
                'action' => 'draft',
            ]);

        $post = SocialPost::firstOrFail();
        $response->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('success', 'The video was sent to your TikTok inbox. Add or edit its description in TikTok before publishing.');

        $this->assertDatabaseHas('social_post_publications', [
            'social_post_id' => $post->id,
            'external_id' => 'draft-file-123',
            'status' => 'processing',
        ]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/inbox/video/init/'
            && $request['source_info']['source'] === 'FILE_UPLOAD'
            && ! isset($request['post_info']));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://upload.example.com/draft-video'
            && $request->method() === 'PUT'
            && $request->header('Content-Range') === ['bytes 0-10239/10240']);
    }

    public function test_admin_can_publish_a_video_url_to_youtube(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/upload/youtube/v3/videos*' => Http::response([], 200, [
                'Location' => 'https://upload.example.com/youtube-video',
            ]),
            'https://upload.example.com/youtube-video' => Http::response(['id' => 'youtube-video-123']),
        ]);
        Storage::fake('public');

        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Resort Collection',
            'pdf_path' => 'catalogs/resort.pdf',
        ]);
        $connection = $this->createConnection(SocialProvider::YouTube, 'Shop YouTube');
        $connection->update(['token_expires_at' => now()->addHour()]);

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Discover the resort collection.',
                'source' => 'upload',
                'video_file' => UploadedFile::fake()
                    ->createWithContent('resort.mp4', str_repeat('b', 10240))
                    ->mimeType('video/mp4'),
                'connections' => [$connection->id],
                'action' => 'publish',
            ]);

        $post = SocialPost::firstOrFail();
        $response->assertRedirect(route('posts.show', $post))
            ->assertSessionHas('success', 'Video published successfully.');

        $this->assertDatabaseHas('social_posts', [
            'id' => $post->id,
            'title' => 'Resort Collection',
            'caption' => 'Discover the resort collection.',
            'status' => 'published',
        ]);
        $this->assertDatabaseHas('social_post_publications', [
            'social_post_id' => $post->id,
            'social_connection_id' => $connection->id,
            'status' => 'published',
            'external_id' => 'youtube-video-123',
        ]);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status'
            && $request->method() === 'POST'
            && str_contains($request->body(), 'Discover the resort collection.'));
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://upload.example.com/youtube-video'
            && $request->method() === 'PUT'
            && $request->header('Content-Length') === ['10240']);
    }

    public function test_tiktok_draft_requires_one_tiktok_account(): void
    {
        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Spring Collection',
            'pdf_path' => 'catalogs/spring.pdf',
        ]);
        $tiktok = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.upload'],
        );
        $youtube = $this->createConnection(SocialProvider::YouTube, 'Shop YouTube');

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->from(route('video-posts.create'))
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Spring preview.',
                'source' => 'url',
                'video_url' => 'https://cdn.example.com/spring.mp4',
                'connections' => [$tiktok->id, $youtube->id],
                'action' => 'draft',
            ]);

        $response->assertRedirect(route('video-posts.create'))
            ->assertSessionHasErrors([
                'connections' => 'TikTok draft uploads must target one TikTok account.',
            ]);
        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_tiktok_draft_requires_the_video_upload_scope(): void
    {
        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Monsoon Collection',
            'pdf_path' => 'catalogs/monsoon.pdf',
        ]);
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.publish'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->from(route('video-posts.create'))
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Monsoon preview.',
                'source' => 'url',
                'video_url' => 'https://cdn.example.com/monsoon.mp4',
                'connections' => [$connection->id],
                'action' => 'draft',
            ]);

        $response->assertRedirect(route('video-posts.create'))
            ->assertSessionHasErrors([
                'connections' => 'Reconnect TikTok and grant the video.upload permission before uploading drafts.',
            ]);
        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_tiktok_direct_publish_requires_the_video_publish_scope(): void
    {
        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'Autumn Collection',
            'pdf_path' => 'catalogs/autumn.pdf',
        ]);
        $connection = $this->createConnection(
            SocialProvider::TikTok,
            'Shop TikTok',
            ['scope' => 'user.info.basic,video.upload'],
        );

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->from(route('video-posts.create'))
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'Autumn preview.',
                'source' => 'url',
                'video_url' => 'https://cdn.example.com/autumn.mp4',
                'connections' => [$connection->id],
                'action' => 'publish',
            ]);

        $response->assertRedirect(route('video-posts.create'))
            ->assertSessionHasErrors([
                'connections' => 'Reconnect TikTok and grant the video.publish permission before publishing.',
            ]);
        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_video_url_must_use_https(): void
    {
        $admin = User::factory()->create();
        $catalog = CatalogImport::create([
            'name' => 'City Collection',
            'pdf_path' => 'catalogs/city.pdf',
        ]);
        $connection = $this->createConnection(SocialProvider::YouTube, 'Shop YouTube');

        $response = $this->withSession(['admin_user_id' => $admin->id])
            ->from(route('video-posts.create'))
            ->post(route('video-posts.store'), [
                'catalog_import_id' => $catalog->id,
                'description' => 'City preview.',
                'source' => 'url',
                'video_url' => 'http://cdn.example.com/city.mp4',
                'connections' => [$connection->id],
                'action' => 'publish',
            ]);

        $response->assertRedirect(route('video-posts.create'))
            ->assertSessionHasErrors([
                'video_url' => 'Video URLs must use HTTPS.',
            ]);
        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_tiktok_inbox_upload_status_is_saved_as_a_draft(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response([
                'data' => ['status' => 'SEND_TO_USER_INBOX'],
                'error' => ['code' => 'ok'],
            ]),
        ]);

        $admin = User::factory()->create();
        $connection = $this->createConnection(SocialProvider::TikTok, 'Shop TikTok');
        $post = SocialPost::create([
            'title' => 'Fall collection',
            'caption' => 'Fall preview.',
            'media_type' => 'video',
            'video_url' => 'https://cdn.example.com/fall.mp4',
            'status' => 'processing',
        ]);
        $publication = SocialPostPublication::create([
            'social_post_id' => $post->id,
            'social_connection_id' => $connection->id,
            'provider' => SocialProvider::TikTok,
            'status' => 'processing',
            'external_id' => 'inbox-123',
        ]);

        Artisan::call('social:check-tiktok');

        $this->assertDatabaseHas('social_post_publications', [
            'id' => $publication->id,
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('social_posts', [
            'id' => $post->id,
            'status' => 'draft',
            'published_at' => null,
        ]);

        $this->withSession(['admin_user_id' => $admin->id])
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee('Add or edit its description and publish it from TikTok.')
            ->assertDontSee('Publish / Retry');

        $this->withSession(['admin_user_id' => $admin->id])
            ->post(route('posts.publish', $post))
            ->assertSessionHas('error', 'This video is waiting in TikTok. Add its description and publish it from TikTok.');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://open.tiktokapis.com/v2/post/publish/status/fetch/'
            && $request['publish_id'] === 'inbox-123');
    }

    private function createConnection(
        SocialProvider $provider,
        string $name,
        array $metadata = [],
    ): SocialConnection {
        return SocialConnection::create([
            'provider' => $provider,
            'name' => $name,
            'external_id' => strtolower($provider->value).'-'.strtolower(str_replace(' ', '-', $name)),
            'access_token' => 'test-access-token',
            'metadata' => $metadata,
            'active' => true,
            'status' => 'connected',
        ]);
    }
}

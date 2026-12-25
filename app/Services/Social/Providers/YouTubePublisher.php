<?php

namespace App\Services\Social\Providers;

use App\Contracts\SocialPublisher;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class YouTubePublisher implements SocialPublisher
{
    public function updatePublished(SocialPost $post, SocialConnection $connection, SocialPostPublication $publication): array
    {
        if (! $publication->external_id) {
            throw new RuntimeException('YouTube publication has no video ID.');
        }
        $token = $this->token($connection);
        $base = rtrim(config('social.youtube.api_url'), '/');
        $current = Http::connectTimeout(5)->timeout(20)->withToken($token)->get("$base/youtube/v3/videos", ['part' => 'snippet', 'id' => $publication->external_id]);
        if ($current->failed()) {
            throw new RuntimeException('YouTube video lookup failed: '.$current->body());
        }
        $snippet = $current->json('items.0.snippet');
        if (! is_array($snippet)) {
            throw new RuntimeException('YouTube video lookup returned no snippet.');
        }
        $writableSnippet = array_filter([
            'title' => $this->soldOutTitle($post->title),
            'description' => $post->caption ?? '',
            'categoryId' => $snippet['categoryId'] ?? null,
            'tags' => $snippet['tags'] ?? null,
            'defaultLanguage' => $snippet['defaultLanguage'] ?? null,
            'defaultAudioLanguage' => $snippet['defaultAudioLanguage'] ?? null,
        ], fn ($value) => $value !== null);
        $response = Http::connectTimeout(5)->timeout(20)->withToken($token)->asJson()->put("$base/youtube/v3/videos?part=snippet", [
            'id' => $publication->external_id,
            'snippet' => $writableSnippet,
        ]);
        if ($response->failed()) {
            throw new RuntimeException('YouTube video update failed: '.$response->body());
        }

        return ['response' => $response->json()];
    }

    public function publish(SocialPost $post, SocialConnection $connection, SocialPostPublication $publication): array
    {
        if ($post->media_type !== 'video' || ! $post->video_url) {
            throw new RuntimeException('YouTube requires a public video URL.');
        }
        $token = $this->token($connection);
        $video = Http::timeout(120)->get($post->video_url);
        if ($video->failed()) {
            throw new RuntimeException('YouTube could not fetch the video URL.');
        }
        $type = $video->header('Content-Type', 'video/mp4');
        $meta = ['snippet' => ['title' => mb_substr($post->title ?: 'Golden Cloth House', 0, 100), 'description' => $post->caption, 'categoryId' => '22'], 'status' => ['privacyStatus' => 'public']];
        $init = Http::withToken($token)->withHeaders(['X-Upload-Content-Length' => strlen($video->body()), 'X-Upload-Content-Type' => $type])->withBody(json_encode($meta), 'application/json; charset=UTF-8')->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status');
        if ($init->failed() || ! $init->header('Location')) {
            throw new RuntimeException('YouTube upload session failed: '.$init->body());
        }
        $upload = Http::withToken($token)->withBody($video->body(), $type)->put($init->header('Location'));
        if ($upload->failed()) {
            throw new RuntimeException('YouTube upload failed: '.$upload->body());
        }

        return ['external_id' => $upload->json('id'), 'response' => $upload->json()];
    }

    public function publishVideoFile(
        SocialPost $post,
        SocialConnection $connection,
        SocialPostPublication $publication,
        string $filePath,
        string $mimeType,
    ): array {
        $videoSize = filesize($filePath);

        if ($videoSize === false || $videoSize < 1) {
            throw new RuntimeException('The stored video file is empty or unavailable.');
        }

        $token = $this->token($connection);
        $base = rtrim(config('social.youtube.api_url'), '/');
        $metadata = [
            'snippet' => [
                'title' => mb_substr($post->title ?: 'Golden Cloth House', 0, 100),
                'description' => $post->caption,
                'categoryId' => '22',
            ],
            'status' => ['privacyStatus' => 'public'],
        ];
        $init = Http::connectTimeout(5)
            ->timeout(30)
            ->withToken($token)
            ->withHeaders([
                'X-Upload-Content-Length' => (string) $videoSize,
                'X-Upload-Content-Type' => $mimeType,
            ])
            ->withBody(json_encode($metadata, JSON_THROW_ON_ERROR), 'application/json; charset=UTF-8')
            ->post("$base/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status");

        if ($init->failed() || ! $init->header('Location')) {
            throw new RuntimeException('YouTube upload session failed: '.$init->body());
        }

        $file = fopen($filePath, 'rb');

        if ($file === false) {
            throw new RuntimeException('The stored video file could not be opened for YouTube upload.');
        }

        try {
            $upload = Http::connectTimeout(10)
                ->timeout(600)
                ->withToken($token)
                ->withHeaders(['Content-Length' => (string) $videoSize])
                ->withBody($file, $mimeType)
                ->put($init->header('Location'));
        } finally {
            fclose($file);
        }

        if ($upload->failed()) {
            throw new RuntimeException('YouTube upload failed: '.$upload->body());
        }

        return ['external_id' => $upload->json('id'), 'response' => $upload->json()];
    }

    private function token(SocialConnection $c): string
    {
        if ($c->token_expires_at?->isFuture()) {
            return $c->access_token;
        }
        if (! $c->refresh_token) {
            throw new RuntimeException('YouTube token expired and no refresh token is available.');
        }
        $cfg = config('social.oauth.youtube');
        $r = Http::asForm()->post($cfg['token_url'], ['client_id' => $cfg['client_id'], 'client_secret' => $cfg['client_secret'], 'refresh_token' => $c->refresh_token, 'grant_type' => 'refresh_token']);
        if ($r->failed()) {
            throw new RuntimeException('YouTube token refresh failed: '.$r->body());
        }
        $c->update(['access_token' => $r->json('access_token'), 'token_expires_at' => now()->addSeconds((int) $r->json('expires_in', 3600))]);

        return $r->json('access_token');
    }

    private function soldOutTitle(?string $title): string
    {
        $title = trim($title ?: 'Golden Cloth House');
        $suffix = ' - SOLD OUT';
        if (mb_stripos($title, 'SOLD OUT') === false) {
            $title .= $suffix;
        }
        if (mb_strlen($title) > 100) {
            $title = mb_substr($title, 0, 100 - mb_strlen($suffix));
            if (mb_stripos($title, 'SOLD OUT') === false) {
                $title .= $suffix;
            }
        }

        return mb_substr($title, 0, 100);
    }
}

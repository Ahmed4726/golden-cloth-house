<?php

namespace App\Services\Social\Providers;

use App\Contracts\SocialPublisher;
use App\Exceptions\UnsupportedSocialPostUpdate;
use App\Models\SocialConnection;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikTokPublisher implements SocialPublisher
{
    public function updatePublished(SocialPost $post, SocialConnection $connection, SocialPostPublication $publication): array
    {
        throw new UnsupportedSocialPostUpdate('TikTok does not provide a post-edit endpoint for published content.');
    }

    public function publish(SocialPost $post, SocialConnection $connection, SocialPostPublication $publication): array
    {
        if (! $connection->access_token) {
            throw new RuntimeException('TikTok connection has no access token.');
        }
        $base = rtrim(config('social.tiktok.api_url'), '/');
        $h = ['Authorization' => 'Bearer '.$connection->access_token, 'Content-Type' => 'application/json; charset=UTF-8'];
        $creator = Http::withHeaders($h)->send('POST', "$base/v2/post/publish/creator_info/query/");
        if ($creator->failed() || $creator->json('error.code') !== 'ok') {
            throw new RuntimeException('TikTok creator info failed: '.$creator->body());
        }
        $privacy = $creator->json('data.privacy_level_options.0');
        if (! $privacy) {
            throw new RuntimeException('TikTok returned no privacy level.');
        }
        if ($post->media_type === 'video') {
            if (! $post->video_url) {
                throw new RuntimeException('TikTok requires a public video URL.');
            }
            $r = Http::withHeaders($h)->post("$base/v2/post/publish/video/init/", ['post_info' => ['title' => $post->caption, 'privacy_level' => $privacy], 'source_info' => ['source' => 'PULL_FROM_URL', 'video_url' => $post->video_url]]);
        } else {
            $images = $post->media_urls ?? [];
            if (! $images) {
                throw new RuntimeException('TikTok requires public image URLs.');
            }
            $r = Http::withHeaders($h)->post("$base/v2/post/publish/content/init/", ['post_info' => ['title' => $post->caption, 'description' => $post->caption], 'source_info' => ['source' => 'PULL_FROM_URL', 'photo_cover_index' => 0, 'photo_images' => array_values($images)], 'post_mode' => 'DIRECT_POST', 'media_type' => 'PHOTO']);
        }
        if ($r->failed() || $r->json('error.code') !== 'ok') {
            throw new RuntimeException('TikTok publish failed: '.$r->body());
        }

        return ['external_id' => $r->json('data.publish_id'), 'response' => $r->json(), 'pending' => true];
    }

    public function publishVideoFile(
        SocialPost $post,
        SocialConnection $connection,
        SocialPostPublication $publication,
        string $filePath,
        string $mimeType
    ): array {
        $headers = $this->headers($connection);
        $creator = Http::withHeaders($headers)->send('POST', $this->endpoint('post/publish/creator_info/query/'));

        if ($creator->failed() || $creator->json('error.code') !== 'ok') {
            throw new RuntimeException('TikTok creator info failed: '.$creator->body());
        }

        $privacy = $creator->json('data.privacy_level_options.0');

        if (! is_string($privacy) || $privacy === '') {
            throw new RuntimeException('TikTok returned no privacy level.');
        }

        $upload = $this->initializeVideoUpload(
            connection: $connection,
            endpoint: 'post/publish/video/init/',
            sourceInfo: $this->fileSourceInfo($filePath),
            postInfo: ['title' => $post->caption, 'privacy_level' => $privacy],
        );

        $uploadUrl = $upload['upload_url'] ?? null;

        if (! is_string($uploadUrl) || $uploadUrl === '') {
            throw new RuntimeException('TikTok did not return a video upload URL.');
        }

        $this->sendVideoFile($uploadUrl, $filePath, $mimeType);

        return [
            'external_id' => $upload['publish_id'],
            'response' => $upload['response'],
            'pending' => true,
        ];
    }

    public function uploadVideoAsDraft(
        SocialPost $post,
        SocialConnection $connection,
        SocialPostPublication $publication,
        ?string $filePath,
        string $mimeType,
    ): array {
        $sourceInfo = $filePath !== null
            ? $this->fileSourceInfo($filePath)
            : ['source' => 'PULL_FROM_URL', 'video_url' => $post->video_url];

        $upload = $this->initializeVideoUpload(
            connection: $connection,
            endpoint: 'post/publish/inbox/video/init/',
            sourceInfo: $sourceInfo,
        );

        if ($filePath !== null) {
            $uploadUrl = $upload['upload_url'] ?? null;

            if (! is_string($uploadUrl) || $uploadUrl === '') {
                throw new RuntimeException('TikTok did not return a video upload URL.');
            }

            $this->sendVideoFile($uploadUrl, $filePath, $mimeType);
        }

        return [
            'external_id' => $upload['publish_id'],
            'response' => $upload['response'],
            'pending' => true,
            'draft_upload' => true,
        ];
    }

    /**
     * @return array{publish_id: string, upload_url?: string, response: array<string, mixed>}
     */
    private function initializeVideoUpload(
        SocialConnection $connection,
        string $endpoint,
        array $sourceInfo,
        ?array $postInfo = null,
    ): array {
        $payload = ['source_info' => $sourceInfo];

        if ($postInfo !== null) {
            $payload['post_info'] = $postInfo;
        }

        $response = Http::withHeaders($this->headers($connection))
            ->connectTimeout(10)
            ->timeout(30)
            ->post($this->endpoint($endpoint), $payload);

        if ($response->failed() || $response->json('error.code') !== 'ok') {
            throw new RuntimeException('TikTok video upload initialization failed: '.$response->body());
        }

        $publishId = $response->json('data.publish_id');

        if (! is_string($publishId) || $publishId === '') {
            throw new RuntimeException('TikTok did not return a video upload ID.');
        }

        $result = ['publish_id' => $publishId, 'response' => $response->json()];
        $uploadUrl = $response->json('data.upload_url');

        if (is_string($uploadUrl) && $uploadUrl !== '') {
            $result['upload_url'] = $uploadUrl;
        }

        return $result;
    }

    /**
     * @return array{source: string, video_size: int, chunk_size: int, total_chunk_count: int}
     */
    private function fileSourceInfo(string $filePath): array
    {
        $videoSize = filesize($filePath);

        if ($videoSize === false || $videoSize < 1 || $videoSize > 4 * 1024 * 1024 * 1024) {
            throw new RuntimeException('The video file is empty or exceeds TikTok’s 4 GB limit.');
        }

        [$chunkSize, $chunkCount] = $this->chunkParameters($videoSize);

        return [
            'source' => 'FILE_UPLOAD',
            'video_size' => $videoSize,
            'chunk_size' => $chunkSize,
            'total_chunk_count' => $chunkCount,
        ];
    }

    private function sendVideoFile(string $uploadUrl, string $filePath, string $mimeType): void
    {
        $videoSize = filesize($filePath);

        if ($videoSize === false || $videoSize < 1) {
            throw new RuntimeException('The stored video file is empty or unavailable.');
        }

        [$chunkSize, $chunkCount] = $this->chunkParameters($videoSize);
        $file = fopen($filePath, 'rb');

        if ($file === false) {
            throw new RuntimeException('The stored video file could not be opened for TikTok upload.');
        }

        try {
            $offset = 0;

            for ($chunkIndex = 0; $chunkIndex < $chunkCount; $chunkIndex++) {
                $chunkLength = $chunkIndex === $chunkCount - 1
                    ? (int) $videoSize - $offset
                    : $chunkSize;
                $chunk = stream_get_contents($file, $chunkLength);

                if (! is_string($chunk) || strlen($chunk) !== $chunkLength) {
                    throw new RuntimeException('The stored video file could not be read completely.');
                }

                $lastByte = $offset + $chunkLength - 1;
                $response = Http::connectTimeout(10)
                    ->timeout(180)
                    ->withHeaders([
                        'Content-Length' => (string) $chunkLength,
                        'Content-Range' => "bytes {$offset}-{$lastByte}/{$videoSize}",
                    ])
                    ->withBody($chunk, $mimeType)
                    ->put($uploadUrl);

                if (! in_array($response->status(), $chunkIndex === $chunkCount - 1 ? [200, 201] : [200, 206], true)) {
                    throw new RuntimeException('TikTok video transfer failed: '.$response->body());
                }

                $offset += $chunkLength;
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function chunkParameters(int $videoSize): array
    {
        $chunkSize = min($videoSize, 64 * 1024 * 1024);
        $chunkCount = max(1, (int) ceil($videoSize / $chunkSize));
        $lastChunkSize = $videoSize - ($chunkSize * ($chunkCount - 1));

        if ($chunkCount > 1 && $lastChunkSize < 5 * 1024 * 1024) {
            $chunkSize = (int) ceil(($videoSize - 5 * 1024 * 1024) / ($chunkCount - 1));
            $chunkCount = (int) ceil($videoSize / $chunkSize);
        }

        return [$chunkSize, $chunkCount];
    }

    /**
     * @return array<string, string>
     */
    private function headers(SocialConnection $connection): array
    {
        if (! $connection->access_token) {
            throw new RuntimeException('TikTok connection has no access token.');
        }

        return [
            'Authorization' => 'Bearer '.$connection->access_token,
            'Content-Type' => 'application/json; charset=UTF-8',
        ];
    }

    private function endpoint(string $path): string
    {
        return rtrim(config('social.tiktok.api_url'), '/').'/v2/'.$path;
    }
}

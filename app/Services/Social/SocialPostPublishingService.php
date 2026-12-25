<?php

namespace App\Services\Social;

use App\Enums\SocialProvider;
use App\Models\SocialPost;
use App\Models\SocialPostPublication;
use App\Services\Social\Providers\TikTokPublisher;
use App\Services\Social\Providers\YouTubePublisher;
use Closure;
use LogicException;
use Throwable;

class SocialPostPublishingService
{
    public function __construct(
        private PublisherManager $manager,
        private TikTokPublisher $tiktokPublisher,
        private YouTubePublisher $youTubePublisher,
    ) {}

    public function publish(SocialPostPublication $publication): bool
    {
        return $this->publishUsing(
            $publication,
            fn (SocialPostPublication $publication): array => $this->manager
                ->driver($publication->connection)
                ->publish($publication->post, $publication->connection, $publication),
        );
    }

    public function publishTikTokVideoFile(
        SocialPostPublication $publication,
        string $filePath,
        string $mimeType,
    ): bool {
        $this->ensureTikTokPublication($publication);

        return $this->publishUsing(
            $publication,
            fn (SocialPostPublication $publication): array => $this->tiktokPublisher->publishVideoFile(
                $publication->post,
                $publication->connection,
                $publication,
                $filePath,
                $mimeType,
            ),
        );
    }

    public function uploadTikTokDraft(
        SocialPostPublication $publication,
        ?string $filePath,
        string $mimeType,
    ): bool {
        $this->ensureTikTokPublication($publication);

        return $this->publishUsing(
            $publication,
            fn (SocialPostPublication $publication): array => $this->tiktokPublisher->uploadVideoAsDraft(
                $publication->post,
                $publication->connection,
                $publication,
                $filePath,
                $mimeType,
            ),
        );
    }

    public function publishYouTubeVideoFile(
        SocialPostPublication $publication,
        string $filePath,
        string $mimeType,
    ): bool {
        $publication->loadMissing('connection');

        if ($publication->connection->provider !== SocialProvider::YouTube) {
            throw new LogicException('YouTube video uploads require a YouTube connection.');
        }

        return $this->publishUsing(
            $publication,
            fn (SocialPostPublication $publication): array => $this->youTubePublisher->publishVideoFile(
                $publication->post,
                $publication->connection,
                $publication,
                $filePath,
                $mimeType,
            ),
        );
    }

    private function publishUsing(SocialPostPublication $publication, Closure $publish): bool
    {
        $publication->loadMissing(['post', 'connection']);
        $publication->increment('attempts');
        $publication->update(['status' => 'processing', 'error' => null]);

        try {
            $result = $publish($publication);
        } catch (Throwable $exception) {
            $error = mb_substr($exception->getMessage(), 0, 5000);

            $publication->update(['status' => 'failed', 'error' => $error]);
            $publication->connection->update(['status' => 'error', 'last_error' => $error]);
            $this->updatePostStatus($publication->post);

            return false;
        }

        $isPending = $result['pending'] ?? false;

        $publication->update([
            'status' => $isPending ? 'processing' : 'published',
            'external_id' => $result['external_id'] ?? null,
            'response' => $result,
            'published_at' => $isPending ? null : now(),
        ]);
        $publication->connection->update([
            'status' => 'connected',
            'last_error' => null,
            'active' => true,
        ]);
        $this->updatePostStatus($publication->post);

        return true;
    }

    private function ensureTikTokPublication(SocialPostPublication $publication): void
    {
        $publication->loadMissing('connection');

        if ($publication->connection->provider !== SocialProvider::TikTok) {
            throw new LogicException('TikTok video upload operations require a TikTok connection.');
        }
    }

    private function updatePostStatus(SocialPost $post): void
    {
        $statuses = $post->publications()->pluck('status');

        if ($statuses->isNotEmpty() && $statuses->every(fn (string $status): bool => $status === 'published')) {
            $post->update(['status' => 'published', 'published_at' => now()]);

            return;
        }

        $status = $statuses->contains('failed')
            ? 'failed'
            : ($statuses->contains('processing') ? 'processing' : 'queued');

        $post->update(['status' => $status, 'published_at' => null]);
    }
}

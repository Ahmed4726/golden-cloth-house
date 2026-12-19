<?php

namespace App\Services\Social;

use App\Exceptions\UnsupportedSocialPostUpdate;
use App\Models\SocialPostPublication;
use Illuminate\Support\Facades\Log;
use Throwable;

class SoldOutSocialPostUpdater
{
    public function __construct(private PublisherManager $publishers) {}

    public function updateForSoldOut(int $publicationId): void
    {
        $publication = SocialPostPublication::query()
            ->with(['post', 'connection'])
            ->find($publicationId);

        if (
            ! $publication
            || $publication->status !== 'published'
            || ! $publication->external_id
        ) {
            return;
        }

        try {
            $result = $this->publishers->driver($publication->connection)
                ->updatePublished($publication->post, $publication->connection, $publication);
        } catch (UnsupportedSocialPostUpdate $exception) {
            $publication->update(['error' => $exception->getMessage()]);

            Log::notice('A published social post could not be updated after its product sold out.', [
                'social_post_publication_id' => $publication->id,
                'provider' => $publication->provider->value,
                'error' => $exception->getMessage(),
            ]);

            return;
        } catch (Throwable $exception) {
            $error = mb_substr($exception->getMessage(), 0, 5000);
            $publication->update(['error' => $error]);

            Log::error('Failed to update a published social post after its product sold out.', [
                'social_post_publication_id' => $publication->id,
                'provider' => $publication->provider->value,
                'error' => $error,
            ]);

            return;
        }

        $updateMode = $result['mode'] ?? 'caption';
        $response = [
            ...($publication->response ?? []),
            'sold_out_updated_at' => now()->toIso8601String(),
            'sold_out_update_mode' => $updateMode,
        ];

        if (isset($result['comment_id'])) {
            $response['sold_out_comment_id'] = $result['comment_id'];
        }

        if (isset($result['pin_status'])) {
            $response['sold_out_comment_pin_status'] = $result['pin_status'];
        }

        $publication->update([
            'error' => $updateMode === 'comment'
                ? 'Instagram comments cannot be pinned through the API; the SOLD OUT comment was posted and needs to be pinned manually in Instagram.'
                : null,
            'response' => $response,
        ]);
    }
}

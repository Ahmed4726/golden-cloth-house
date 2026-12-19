<?php

namespace App\Services\Social;

use App\Enums\SocialProvider;
use App\Exceptions\UnsupportedSocialPostUpdate;
use App\Models\SocialConnection;
use App\Models\SocialPostPublication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

class SoldOutSocialPostUpdater
{
    public function __construct(private PublisherManager $publishers) {}

    public function retrySoldOutInstagramPublicationsFor(SocialConnection $connection): void
    {
        if ($connection->provider !== SocialProvider::Instagram) {
            return;
        }

        $publications = SocialPostPublication::query()
            ->where('social_connection_id', $connection->id)
            ->where('provider', SocialProvider::Instagram)
            ->where('status', 'published')
            ->whereNotNull('external_id')
            ->whereHas('post.product', fn (Builder $query) => $query->where('stock_quantity', 0))
            ->get(['id', 'response']);

        foreach ($publications as $publication) {
            if (! empty($publication->response['sold_out_comment_id'])) {
                continue;
            }

            $this->updateForSoldOut($publication->id);
        }
    }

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

        $publication->update([
            'error' => null,
            'response' => $response,
        ]);
    }
}

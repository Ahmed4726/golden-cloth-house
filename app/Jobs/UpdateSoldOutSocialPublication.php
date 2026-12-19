<?php

namespace App\Jobs;

use App\Exceptions\UnsupportedSocialPostUpdate;
use App\Models\SocialPostPublication;
use App\Services\Social\PublisherManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class UpdateSoldOutSocialPublication implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 40;

    public function __construct(public int $publicationId) {}

    public function handle(PublisherManager $publishers): void
    {
        $publication = SocialPostPublication::query()
            ->with(['post', 'connection'])
            ->find($this->publicationId);

        if (
            ! $publication
            || $publication->status !== 'published'
            || ! $publication->external_id
        ) {
            return;
        }

        try {
            $publishers->driver($publication->connection)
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
            $publication->update(['error' => mb_substr($exception->getMessage(), 0, 5000)]);

            throw $exception;
        }

        $publication->update([
            'error' => null,
            'response' => [
                ...($publication->response ?? []),
                'sold_out_updated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $publication = SocialPostPublication::query()->find($this->publicationId);

        if (! $publication || ! $exception) {
            return;
        }

        $error = mb_substr($exception->getMessage(), 0, 5000);
        $publication->update(['error' => $error]);

        Log::error('Failed to update a published social post after its product sold out.', [
            'social_post_publication_id' => $publication->id,
            'provider' => $publication->provider->value,
            'error' => $error,
        ]);
    }
}

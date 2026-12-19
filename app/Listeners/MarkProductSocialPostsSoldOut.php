<?php

namespace App\Listeners;

use App\Events\ProductSoldOut;
use App\Models\Product;
use App\Services\Social\SoldOutSocialPostUpdater;
use Illuminate\Support\Facades\DB;

class MarkProductSocialPostsSoldOut
{
    private const SOLD_OUT_CAPTION_MARKER = '#sold 🧾🏷️SOLD OUT🏷️🧾';

    public function __construct(private SoldOutSocialPostUpdater $updater) {}

    public function handle(ProductSoldOut $event): void
    {
        $product = Product::query()
            ->with('socialPosts.publications')
            ->find($event->productId);

        if (! $product || (int) $product->stock_quantity !== 0) {
            return;
        }

        foreach ($product->socialPosts as $post) {
            $post->update([
                'title' => $this->appendSoldOutMarker($post->title, ' - ', 255),
                'caption' => $this->prependSoldOutCaptionMarker($post->caption),
            ]);

            foreach ($post->publications as $publication) {
                if ($publication->status === 'published' && $publication->external_id) {
                    $publicationId = $publication->id;

                    DB::afterCommit(fn () => $this->updater->updateForSoldOut($publicationId));
                }
            }
        }
    }

    private function appendSoldOutMarker(?string $value, string $separator, ?int $maximumLength = null): string
    {
        $value = trim((string) $value);

        if (stripos($value, 'SOLD OUT') !== false) {
            return $value;
        }

        if ($value === '') {
            return 'SOLD OUT';
        }

        if ($maximumLength !== null) {
            $value = mb_substr($value, 0, $maximumLength - mb_strlen($separator) - mb_strlen('SOLD OUT'));
        }

        return $value.$separator.'SOLD OUT';
    }

    private function prependSoldOutCaptionMarker(?string $value): string
    {
        $caption = trim((string) $value);
        $caption = preg_replace('/(?:^|\R)\s*SOLD OUT\s*$/iu', '', $caption) ?? $caption;
        $caption = trim($caption);

        if (str_starts_with($caption, self::SOLD_OUT_CAPTION_MARKER)) {
            return $caption;
        }

        return $caption === ''
            ? self::SOLD_OUT_CAPTION_MARKER
            : self::SOLD_OUT_CAPTION_MARKER."\n\n".$caption;
    }
}

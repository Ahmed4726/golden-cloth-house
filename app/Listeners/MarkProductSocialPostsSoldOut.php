<?php

namespace App\Listeners;

use App\Events\ProductSoldOut;
use App\Jobs\UpdateSoldOutSocialPublication;
use App\Models\Product;

class MarkProductSocialPostsSoldOut
{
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
                'caption' => $this->appendSoldOutMarker($post->caption, "\n\n"),
            ]);

            foreach ($post->publications as $publication) {
                if ($publication->status === 'published' && $publication->external_id) {
                    UpdateSoldOutSocialPublication::dispatch($publication->id)->afterCommit();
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
}

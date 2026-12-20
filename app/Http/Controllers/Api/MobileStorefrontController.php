<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\HomepageSlide;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileStorefrontController extends Controller
{
    public function home(): JsonResponse
    {
        return response()->json([
            'store' => [
                'currency' => config('store.currency'),
                'shipping_fee' => config('store.shipping_fee'),
                'free_shipping_threshold' => config('store.free_shipping_threshold'),
                'cod_enabled' => config('store.cod_enabled'),
            ],
            'slides' => HomepageSlide::query()
                ->where('active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->map(fn (HomepageSlide $slide): array => [
                    'id' => $slide->id,
                    'title' => $slide->title,
                    'subtitle' => $slide->subtitle,
                    'description' => $slide->description,
                    'button_text' => $slide->button_text,
                    'button_url' => $slide->button_url,
                    'image_url' => $slide->imageUrl(1280)
                        ? url($slide->imageUrl(1280))
                        : null,
                ]),
            'categories' => Category::query()
                ->where('active', true)
                ->withCount(['products as active_products_count' => fn (Builder $query) => $query
                    ->where('active', true)
                    ->where('stock_quantity', '>', 0)])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->filter(fn (Category $category): bool => $category->active_products_count > 0)
                ->values()
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'slug' => $category->slug,
                ]),
            'featured_products' => $this->productQuery()
                ->where('featured', true)
                ->orderBy('sort_order')
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (Product $product): array => $this->productData($product)),
            'new_arrivals' => $this->productQuery()
                ->where('stock_quantity', '>', 0)
                ->latest('id')
                ->limit(12)
                ->get()
                ->map(fn (Product $product): array => $this->productData($product)),
            'sale_products' => $this->productQuery()
                ->whereNotNull('compare_at_price')
                ->whereColumn('compare_at_price', '>', 'price')
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (Product $product): array => $this->productData($product)),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:120'],
            'brand' => ['nullable', 'integer', 'min:1'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:featured,price_low,price_high,name_az,newest'],
            'sale' => ['nullable', 'boolean'],
            'in_stock' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($filters['q'] ?? '');
        $products = $this->productQuery()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('category', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('brand', fn (Builder $brandQuery) => $brandQuery
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['category'] ?? null, function (Builder $query, string $category): void {
                $query->where(function (Builder $query) use ($category): void {
                    if (ctype_digit($category)) {
                        $query->where('category_id', (int) $category);
                    } else {
                        $query->whereHas('categoryRelation', fn (Builder $categoryQuery) => $categoryQuery
                            ->where('slug', $category)
                            ->orWhere('name', $category))
                            ->orWhere('category', $category);
                    }
                });
            })
            ->when($filters['brand'] ?? null, fn (Builder $query, int $brandId) => $query->where('brand_id', $brandId))
            ->when(isset($filters['min_price']), fn (Builder $query) => $query->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $query) => $query->where('price', '<=', $filters['max_price']))
            ->when($request->boolean('sale'), fn (Builder $query) => $query
                ->whereNotNull('compare_at_price')
                ->whereColumn('compare_at_price', '>', 'price'))
            ->when($request->boolean('in_stock'), fn (Builder $query) => $query->where('stock_quantity', '>', 0));

        match ($filters['sort'] ?? 'featured') {
            'price_low' => $products->orderBy('price')->orderBy('id'),
            'price_high' => $products->orderByDesc('price')->orderBy('id'),
            'name_az' => $products->orderBy('name')->orderBy('id'),
            'newest' => $products->latest('id'),
            default => $products->orderByDesc('featured')->orderBy('sort_order')->orderByDesc('id'),
        };

        $page = $products->paginate(24);

        return response()->json([
            'data' => $page->getCollection()
                ->map(fn (Product $product): array => $this->productData($product)),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function show(Product $product): JsonResponse
    {
        abort_unless($product->active, 404);

        $product->load(['categoryRelation:id,name,slug', 'brand:id,name,slug']);
        $relatedProducts = $this->productQuery()
            ->whereKeyNot($product->id)
            ->when(
                $product->category_id,
                fn (Builder $query, int $categoryId) => $query->where('category_id', $categoryId)
            )
            ->latest('id')
            ->limit(8)
            ->get();

        return response()->json([
            'product' => [
                ...$this->productData($product),
                'description' => $product->description,
                'category_id' => $product->category_id,
                'category_name' => $product->categoryRelation?->name ?? $product->category,
                'brand_id' => $product->brand_id,
                'brand_name' => $product->brand?->name,
                'gender' => $product->gender,
                'wear_type' => $product->wear_type,
                'piece_count' => $product->piece_count,
                'included_pieces' => $product->included_pieces ?? [],
                'piece_lengths' => $product->piece_lengths ?? [],
                'fabric' => $product->fabric,
                'season' => $product->season,
                'design_code' => $product->design_code,
            ],
            'related_products' => $relatedProducts
                ->map(fn (Product $related): array => $this->productData($related)),
        ]);
    }

    private function productQuery(): Builder
    {
        return Product::query()
            ->with(['categoryRelation:id,name,slug', 'brand:id,name,slug'])
            ->where('active', true);
    }

    /**
     * @return array<string, mixed>
     */
    private function productData(Product $product): array
    {
        $images = array_map(
            fn (string $image): string => url($product->imageUrl($image, 640)),
            $product->images()
        );

        return [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'price' => $product->price,
            'compare_at_price' => $product->compare_at_price,
            'currency' => $product->currency,
            'stock_quantity' => $product->stock_quantity,
            'category' => $product->categoryRelation?->name ?? $product->category,
            'category_id' => $product->category_id,
            'brand' => $product->brand?->name,
            'featured' => $product->featured,
            'images' => $images,
            'image_url' => $images[0] ?? null,
        ];
    }
}
